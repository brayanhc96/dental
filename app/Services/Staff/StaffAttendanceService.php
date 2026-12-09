<?php

namespace App\Services\Staff;

use App\Enums\AttendanceKind;
use App\Exceptions\DomainRuleException;
use App\Models\AttendanceEvent;
use App\Models\User;
use App\Services\ActivityJournalService;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Asistencia del personal (réplica DentalPin `staff_attendance`): marcaciones de entrada/salida,
 * estado actual y reporte diario por pares entrada→salida. Sin turnos, horas extra ni planilla.
 * Las marcaciones solo se añaden: una corrección es una marcación opuesta posterior.
 */
final class StaffAttendanceService
{
    /** Tolerancia de reloj para marcaciones con hora: más allá de esto es un error de tipeo. */
    public const CLOCK_SKEW_MINUTES = 5;

    /** Hasta cuántos días atrás se busca una entrada abierta para el reporte. */
    private const LOOKBACK_DAYS = 7;

    public function __construct(private readonly ActivityJournalService $journal) {}

    /**
     * Miembros activos de la clínica para el selector, por nombre.
     *
     * @return Collection<int, User>
     */
    public function members(): Collection
    {
        return User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);
    }

    /**
     * Registra una marcación. El autor sale de la sesión; la persona marcada debe ser de la clínica.
     * La alternancia es por posición: la nueva marcación debe ser distinta de la anterior y de la siguiente
     * (así una marcación con hora pasada no se cuela entre dos del mismo tipo).
     */
    public function clock(int $userId, AttendanceKind $kind, User $actor, ?CarbonInterface $at = null, ?string $note = null): AttendanceEvent
    {
        $member = User::query()->find($userId);
        if ($member === null) {
            throw new DomainRuleException('Elige un miembro del equipo de esta clínica.', 'user_id', 'user_not_found');
        }

        $note = $note === null ? null : trim($note);
        if ($note !== null && mb_strlen($note) > 255) {
            throw new DomainRuleException('La nota no puede pasar de 255 caracteres.', 'note', 'note_too_long');
        }

        $at = CarbonImmutable::instance($at ?? now())->utc();
        if ($at->greaterThan(now()->utc()->addMinutes(self::CLOCK_SKEW_MINUTES))) {
            throw new DomainRuleException('La hora de la marcación está en el futuro.', 'at', 'future_punch');
        }

        return DB::transaction(function () use ($member, $kind, $actor, $at, $note): AttendanceEvent {
            // Serializa las marcaciones de la misma persona bloqueando su fila (evita el deadlock de los
            // bloqueos de hueco de InnoDB cuando aún no tiene marcaciones).
            User::query()->whereKey($member->id)->lockForUpdate()->first();
            $base = AttendanceEvent::query()->where('user_id', $member->id);

            $prev = (clone $base)->where('at', '<=', $at)
                ->orderByDesc('at')->orderByDesc('created_at')->orderByDesc('id')->first();
            $next = (clone $base)->where('at', '>', $at)
                ->orderBy('at')->orderBy('created_at')->orderBy('id')->first();

            if ($prev?->kind === $kind || $next?->kind === $kind) {
                throw new DomainRuleException(
                    $kind === AttendanceKind::In ? 'Ya tiene marcada la entrada.' : 'Ya tiene marcada la salida.',
                    'kind',
                    'already_clocked',
                );
            }

            $event = AttendanceEvent::query()->create([
                'user_id' => $member->id,
                'kind' => $kind,
                'at' => $at,
                'note' => $note === '' ? null : $note,
                'created_by' => $actor->id,
            ]);

            // DentalPin publica `staff_attendance.clocked` y lo consume el diario de actividad.
            $this->journal->record('staff_attendance.clocked', (int) $event->clinic_id, [
                'event_id' => $event->id,
                'actor_id' => $actor->id,
                'user_id' => $member->id,
                'kind' => $kind->value,
                'created_by' => $actor->id,
            ]);

            return $event;
        });
    }

    /**
     * Marcaciones (más recientes primero), filtrables por persona y por día de la clínica.
     *
     * @return Collection<int, AttendanceEvent>
     */
    public function events(?int $userId = null, ?string $dayYmd = null, int $limit = 100): Collection
    {
        $query = AttendanceEvent::query()->with('user:id,name');
        if ($userId !== null) {
            $query->where('user_id', $userId);
        }
        if ($dayYmd !== null) {
            [$start, $end] = $this->dayBounds($dayYmd);
            $query->where('at', '>=', $start)->where('at', '<', $end);
        }

        return $query->orderByDesc('at')->orderByDesc('id')->limit(max(1, min($limit, 500)))->get();
    }

    /**
     * Estado actual: dentro desde la última entrada, o fuera (desde la última salida, si hay).
     *
     * @return array{state: AttendanceKind, since: CarbonInterface|null}
     */
    public function status(int $userId): array
    {
        if (User::query()->find($userId) === null) {
            throw new DomainRuleException('Elige un miembro del equipo de esta clínica.', 'user_id', 'user_not_found');
        }

        $last = AttendanceEvent::query()->where('user_id', $userId)
            ->orderByDesc('at')->orderByDesc('created_at')->orderByDesc('id')->first();

        if ($last === null || $last->kind === AttendanceKind::Out) {
            return ['state' => AttendanceKind::Out, 'since' => $last?->at];
        }

        return ['state' => AttendanceKind::In, 'since' => $last->at];
    }

    /**
     * Reporte de un día de la clínica: segundos por miembro emparejando entrada→salida.
     * Cada par se recorta a la ventana del día [00:00, 00:00 siguiente) por ambos lados.
     * «Abierto» solo si no existe ninguna salida posterior (nunca se deduce de la ventana).
     * Una entrada sin salida acumula hasta ahora, sin pasar del fin del día. Una jornada abierta
     * en días anteriores (hasta 7 días atrás) se arrastra al día consultado.
     *
     * @return list<array{user_id: int, full_name: string, seconds: int, open: bool}>
     */
    public function dailyReport(string $dayYmd, ?CarbonInterface $now = null): array
    {
        $now = CarbonImmutable::instance($now ?? now())->utc();
        [$start, $end] = $this->dayBounds($dayYmd);
        $cap = $now->lessThan($end) ? $now : $end;

        $rows = AttendanceEvent::query()->with('user:id,name')
            ->where('at', '>=', $start)->where('at', '<', $end)
            ->orderBy('user_id')->orderBy('at')->orderBy('id')->get();

        /** @var array<int, array{name: string, seconds: int, open_since: CarbonImmutable|null}> $byUser */
        $byUser = [];
        foreach ($rows as $event) {
            $byUser[$event->user_id] ??= ['name' => (string) $event->user?->name, 'seconds' => 0, 'open_since' => null];
        }

        $pre = AttendanceEvent::query()->with('user:id,name')
            ->where('at', '>=', $start->subDays(self::LOOKBACK_DAYS))->where('at', '<', $start)
            ->orderBy('user_id')->orderByDesc('at')->orderByDesc('id')->get();
        $seen = [];
        foreach ($pre as $event) {
            if (isset($seen[$event->user_id])) {
                continue;
            }
            $seen[$event->user_id] = true;
            if ($event->kind === AttendanceKind::In) {
                $byUser[$event->user_id] ??= ['name' => (string) $event->user?->name, 'seconds' => 0, 'open_since' => null];
                $byUser[$event->user_id]['open_since'] = CarbonImmutable::instance($event->at)->utc();
            }
        }

        foreach ($rows as $event) {
            $slot = &$byUser[$event->user_id];
            $at = CarbonImmutable::instance($event->at)->utc();
            if ($event->kind === AttendanceKind::In) {
                $slot['open_since'] = $at;
            } elseif ($slot['open_since'] !== null) {
                $slot['seconds'] += $this->clipped($slot['open_since'], $at, $start, $end);
                $slot['open_since'] = null;
            }
            unset($slot);
        }

        uasort($byUser, fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        $out = [];
        foreach ($byUser as $userId => $slot) {
            $open = false;
            $extra = 0;
            if ($slot['open_since'] !== null) {
                $later = AttendanceEvent::query()->where('user_id', $userId)
                    ->where('kind', AttendanceKind::Out->value)->where('at', '>', $slot['open_since'])
                    ->orderBy('at')->value('at');
                if ($later === null) {
                    $open = true;
                    $from = $slot['open_since']->greaterThan($start) ? $slot['open_since'] : $start;
                    if ($cap->greaterThan($from)) {
                        $extra = (int) $from->diffInSeconds($cap);
                    }
                } else {
                    $closedAt = $later instanceof CarbonInterface ? CarbonImmutable::instance($later)->utc() : CarbonImmutable::parse((string) $later, 'UTC');
                    $slot['seconds'] += $this->clipped($slot['open_since'], $closedAt, $start, $end);
                }
            }
            $out[] = ['user_id' => (int) $userId, 'full_name' => $slot['name'], 'seconds' => $slot['seconds'] + $extra, 'open' => $open];
        }

        return $out;
    }

    /**
     * Ventana semiabierta del día en la zona de la clínica, en UTC: [00:00, 00:00 siguiente).
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function dayBounds(string $dayYmd): array
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $dayYmd, $m) !== 1 || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            throw new DomainRuleException('Ingresa una fecha válida.', 'day', 'invalid_day');
        }
        $local = CarbonImmutable::parse($dayYmd, ClinicClock::timezone())->startOfDay();

        return [$local->utc(), $local->addDay()->utc()];
    }

    private function clipped(CarbonImmutable $in, CarbonImmutable $out, CarbonImmutable $start, CarbonImmutable $end): int
    {
        $from = $in->greaterThan($start) ? $in : $start;
        $to = $out->lessThan($end) ? $out : $end;

        return $to->greaterThan($from) ? (int) $from->diffInSeconds($to) : 0;
    }
}

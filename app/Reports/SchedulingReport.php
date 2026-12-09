<?php

namespace App\Reports;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Room;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Reporte de agenda (familia `reports.scheduling.read` de DentalPin): citas con inicio en el rango,
 * filtrables por odontólogo y consultorio. Equivalencias de estado: «checked_in» = En espera,
 * «in_treatment» = En atención. Tasas sobre las citas ya decididas (atendidas + canceladas + no asistió).
 */
final class SchedulingReport
{
    /** Estados que cuentan como visita (la referencia excluye canceladas y no asistió; aquí también solicitudes). */
    public const KEPT = ['scheduled', 'confirmed', 'waiting', 'in_chair', 'completed'];

    /** Orden lunes → domingo; clave = DAYOFWEEK de MySQL (1 = domingo). */
    public const DAYS = [2 => 'Lunes', 3 => 'Martes', 4 => 'Miércoles', 5 => 'Jueves', 6 => 'Viernes', 7 => 'Sábado', 1 => 'Domingo'];

    private ?int $dentistId = null;

    private ?int $roomId = null;

    public function filter(?int $dentistId, ?int $roomId): self
    {
        $clone = clone $this;
        $clone->dentistId = $dentistId;
        $clone->roomId = $roomId;

        return $clone;
    }

    /** @return Builder<Appointment> */
    private function base(ReportRange $range): Builder
    {
        return Appointment::query()
            ->where('starts_at', '>=', $range->start)
            ->where('starts_at', '<', $range->end)
            ->when($this->dentistId, fn (Builder $q, int $id) => $q->where('dentist_id', $id))
            ->when($this->roomId, fn (Builder $q, int $id) => $q->where('room_id', $id));
    }

    /** @return array<string, mixed> */
    public function run(ReportRange $range): array
    {
        return [
            'summary' => $this->summary($range),
            'first_visits' => $this->firstVisits($range),
            'by_professional' => $this->byProfessional($range),
            'by_room' => $this->byRoom($range),
            'by_day' => $this->byDayOfWeek($range),
            'lifecycle' => $this->lifecycle($range),
        ];
    }

    /** @return array{total: int, counts: list<array{status: string, label: string, count: int}>, completion_rate: float, cancellation_rate: float, no_show_rate: float} */
    public function summary(ReportRange $range): array
    {
        $rows = $this->base($range)->selectRaw('status, COUNT(*) as n')->groupBy('status')->toBase()->get()->keyBy('status');
        $count = fn (AppointmentStatus $s): int => (int) ($rows->get($s->value)->n ?? 0);

        $counts = [];
        foreach (AppointmentStatus::cases() as $status) {
            $counts[] = ['status' => $status->value, 'label' => $status->label(), 'count' => $count($status)];
        }

        $completed = $count(AppointmentStatus::Completed);
        $cancelled = $count(AppointmentStatus::Cancelled);
        $noShow = $count(AppointmentStatus::NoShow);
        $decided = $completed + $cancelled + $noShow;

        return [
            'total' => (int) $rows->sum('n'),
            'counts' => $counts,
            'completion_rate' => ReportRange::rate($completed, $decided),
            'cancellation_rate' => ReportRange::rate($cancelled, $decided),
            'no_show_rate' => ReportRange::rate($noShow, $decided),
        ];
    }

    /**
     * Primeras visitas: pacientes cuya primera cita no cancelada (de toda la historia) cae en el rango.
     *
     * @return array{new_patients: int, total_appointments: int, first_visit_rate: float}
     */
    public function firstVisits(ReportRange $range): array
    {
        // Primera cita en la clínica (sin filtros); con filtro de odontólogo/consultorio solo se cuentan
        // los pacientes nuevos que en el rango tuvieron cita con ese odontólogo o consultorio.
        $first = Appointment::query()
            ->where('status', '!=', AppointmentStatus::Cancelled->value)
            ->selectRaw('patient_id, MIN(starts_at) as first_at')
            ->groupBy('patient_id');

        $new = (int) Appointment::query()->getQuery()->newQuery()
            ->fromSub($first, 'firsts')
            ->where('first_at', '>=', $range->start)
            ->where('first_at', '<', $range->end)
            ->when($this->dentistId || $this->roomId, fn ($q) => $q->whereIn(
                'patient_id',
                $this->base($range)->where('status', '!=', AppointmentStatus::Cancelled->value)->select('patient_id'),
            ))
            ->count();

        $total = $this->base($range)->where('status', '!=', AppointmentStatus::Cancelled->value)->count();

        return ['new_patients' => $new, 'total_appointments' => $total, 'first_visit_rate' => ReportRange::rate($new, $total)];
    }

    /** @return list<array{name: string, count: int, completed: int, cancelled: int, no_show: int, minutes: int, hours: float}> */
    public function byProfessional(ReportRange $range): array
    {
        $rows = $this->base($range)->selectRaw(
            'dentist_id, COUNT(*) as n,
             SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as done,
             SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as cancelled,
             SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as no_show,
             COALESCE(SUM(CASE WHEN status = ? THEN TIMESTAMPDIFF(MINUTE, starts_at, ends_at) ELSE 0 END), 0) as minutes',
            [AppointmentStatus::Completed->value, AppointmentStatus::Cancelled->value, AppointmentStatus::NoShow->value, AppointmentStatus::Completed->value],
        )->groupBy('dentist_id')->orderByDesc('n')->toBase()->get();

        $names = User::withTrashed()->whereIn('id', $rows->pluck('dentist_id')->all())->pluck('name', 'id');
        $out = [];
        foreach ($rows as $row) {
            $minutes = (int) $row->minutes;
            $out[] = [
                'name' => (string) ($names[$row->dentist_id] ?? 'Usuario eliminado'),
                'count' => (int) $row->n,
                'completed' => (int) $row->done,
                'cancelled' => (int) $row->cancelled,
                'no_show' => (int) $row->no_show,
                'minutes' => $minutes,
                'hours' => round($minutes / 60, 1),
            ];
        }

        return $out;
    }

    /**
     * Uso de consultorios: todas las citas con consultorio (minutos programados), como la referencia.
     *
     * @return list<array{name: string, count: int, completed: int, minutes: int, hours: float}> */
    public function byRoom(ReportRange $range): array
    {
        $rows = $this->base($range)->whereNotNull('room_id')->selectRaw(
            'room_id, COUNT(*) as n, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as done,
             COALESCE(SUM(TIMESTAMPDIFF(MINUTE, starts_at, ends_at)), 0) as minutes',
            [AppointmentStatus::Completed->value],
        )->groupBy('room_id')->toBase()->get();

        $names = Room::query()->withoutGlobalScopes()->whereIn('id', $rows->pluck('room_id')->all())->pluck('name', 'id');
        $out = [];
        foreach ($rows as $row) {
            $minutes = (int) $row->minutes;
            $out[] = [
                'name' => (string) ($names[$row->room_id] ?? 'Consultorio eliminado'),
                'count' => (int) $row->n,
                'completed' => (int) $row->done,
                'minutes' => $minutes,
                'hours' => round($minutes / 60, 1),
            ];
        }
        usort($out, fn (array $a, array $b) => strcmp($a['name'], $b['name']));

        return $out;
    }

    /** @return list<array{day: string, count: int, completed: int, cancelled: int, no_show: int}> */
    public function byDayOfWeek(ReportRange $range): array
    {
        $dow = 'DAYOFWEEK('.ReportRange::local('starts_at').')';
        $rows = $this->base($range)->selectRaw(
            "$dow as dow, COUNT(*) as n,
             SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as done,
             SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as cancelled,
             SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as no_show",
            [AppointmentStatus::Completed->value, AppointmentStatus::Cancelled->value, AppointmentStatus::NoShow->value],
        )->groupByRaw($dow)->toBase()->get()->keyBy('dow');

        $out = [];
        foreach (self::DAYS as $key => $day) {
            $row = $rows->get($key);
            $out[] = [
                'day' => $day,
                'count' => (int) ($row->n ?? 0),
                'completed' => (int) ($row->done ?? 0),
                'cancelled' => (int) ($row->cancelled ?? 0),
                'no_show' => (int) ($row->no_show ?? 0),
            ];
        }

        return $out;
    }

    /**
     * Analítica del ciclo de la cita (referencia: espera, puntualidad y duración real vs. planificada).
     * Espera = llegada → inicio de atención; puntualidad = hora citada → llegada (negativo = antes;
     * «a tiempo» = ±5 min); duración = inicio → fin de atención frente a lo programado.
     *
     * @return array{waiting: array{sample: int, avg: ?float, median: ?float}, punctuality: array{sample: int, avg: ?float, median: ?float, on_time_pct: ?float}, duration: array{sample: int, avg_delta: ?float, overrun: int, under: int}}
     */
    public function lifecycle(ReportRange $range): array
    {
        $rows = $this->base($range)
            ->whereNotNull('checked_in_at')
            ->get(['starts_at', 'ends_at', 'checked_in_at', 'started_at', 'completed_at']);

        $waiting = [];
        $delta = [];
        $duration = [];
        foreach ($rows as $a) {
            $startsAt = self::ts($a->starts_at);
            $endsAt = self::ts($a->ends_at);
            $checkedIn = self::ts($a->checked_in_at);
            $started = self::ts($a->started_at);
            $completed = self::ts($a->completed_at);
            if ($startsAt === null || $endsAt === null || $checkedIn === null) {
                continue;
            }

            $delta[] = ($checkedIn - $startsAt) / 60;
            if ($started !== null && $started >= $checkedIn) {
                $waiting[] = ($started - $checkedIn) / 60;
            }
            if ($started !== null && $completed !== null && $completed >= $started) {
                $duration[] = (($completed - $started) - ($endsAt - $startsAt)) / 60;
            }
        }

        $onTime = count(array_filter($delta, fn (float $d) => abs($d) <= 5));

        return [
            'waiting' => ['sample' => count($waiting), 'avg' => self::avg($waiting), 'median' => self::median($waiting)],
            'punctuality' => [
                'sample' => count($delta),
                'avg' => self::avg($delta),
                'median' => self::median($delta),
                'on_time_pct' => $delta === [] ? null : round($onTime / count($delta) * 100, 1),
            ],
            'duration' => [
                'sample' => count($duration),
                'avg_delta' => self::avg($duration),
                'overrun' => count(array_filter($duration, fn (float $d) => $d > 0)),
                'under' => count(array_filter($duration, fn (float $d) => $d < 0)),
            ],
        ];
    }

    private static function ts(mixed $value): ?int
    {
        return $value instanceof \DateTimeInterface ? $value->getTimestamp() : null;
    }

    /** @param list<float|int> $values */
    private static function avg(array $values): ?float
    {
        return $values === [] ? null : round(array_sum($values) / count($values), 1);
    }

    /** @param list<float|int> $values */
    private static function median(array $values): ?float
    {
        if ($values === []) {
            return null;
        }
        sort($values);
        $n = count($values);
        $mid = intdiv($n, 2);

        return round($n % 2 ? $values[$mid] : ($values[$mid - 1] + $values[$mid]) / 2, 1);
    }
}

<?php

namespace App\Services;

use App\Models\Clinic;
use App\Models\ContactLog;
use App\Models\Patient;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Secuencia de seguimiento 0 / 20 / 65 días (CRM, F1-CRM; criterio compartido con el badge de F1-NOTIF).
 *
 * Supuestos (ver DECISIONES.md, 2026-10-14):
 * - No existe proximo_control: la fecha base es patients.last_visit_on (se fija al completar una cita)
 *   + clinics.default_recall_months (meses sin desbordar: 31-ago + 6 = 28-feb).
 * - Aviso N se considera enviado si hay contact_logs con template recall_notice_N posterior a la última visita.
 * - Aviso 1 al día de vencimiento (0 días), aviso 2 a 20 días, aviso 3 a 65 días.
 * - Tras el aviso 3 el paciente pasa a Reactivar (status exhausted).
 */
final class RecallSequence
{
    /** Días de atraso desde el vencimiento para cada aviso (índice = número de aviso). */
    public const NOTICE_DAYS = [1 => 0, 2 => 20, 3 => 65];

    public const TEMPLATE_PREFIX = 'recall_notice_';

    /** Tope de pacientes evaluados por consulta (badge y listas). */
    public const LIMIT = 300;

    /**
     * @param  Collection<int, Carbon>|null  $noticeTimes  envíos del paciente (precargados)
     * @return array{patient: Patient, due_on: CarbonImmutable, days_overdue: int, notices_sent: int, notice: int, status: string}|null
     */
    public function evaluate(Patient $patient, int $recallMonths, CarbonImmutable $today, ?Collection $noticeTimes = null): ?array
    {
        if ($patient->last_visit_on === null) {
            return null;
        }

        $base = CarbonImmutable::parse((string) $patient->last_visit_on, ClinicClock::timezone());
        $dueOn = $base->addMonthsNoOverflow($recallMonths);
        $daysOverdue = (int) $dueOn->diffInDays($today, false);

        $noticesSent = $noticeTimes !== null
            ? $noticeTimes->filter(fn ($at) => CarbonImmutable::instance($at)->gte($base->utc()))->count()
            : ContactLog::query()
                ->where('patient_id', $patient->id)
                ->where('template_key', 'like', self::TEMPLATE_PREFIX.'%')
                ->where('contacted_at', '>=', $base->utc()->toDateTimeString())
                ->count();

        if ($noticesSent >= count(self::NOTICE_DAYS)) {
            $status = 'exhausted';
            $notice = count(self::NOTICE_DAYS);
        } else {
            $notice = $noticesSent + 1;
            $status = $daysOverdue >= self::NOTICE_DAYS[$notice] ? 'due' : 'waiting';
        }

        return [
            'patient' => $patient,
            'due_on' => $dueOn,
            'days_overdue' => $daysOverdue,
            'notices_sent' => $noticesSent,
            'notice' => $notice,
            'status' => $status,
        ];
    }

    /** Meses de recall del consultorio del usuario actual (por defecto 6). */
    public function clinicMonths(): int
    {
        $clinicId = auth()->user()?->clinic_id;

        if ($clinicId === null) {
            return 6;
        }

        $months = Clinic::query()->whereKey($clinicId)->value('default_recall_months');

        return (int) ($months ?? 6);
    }

    /**
     * Pacientes con vencimiento alcanzado o secuencia agotada. Dos consultas: pacientes y envíos.
     *
     * @return Collection<int, array{patient: Patient, due_on: CarbonImmutable, days_overdue: int, notices_sent: int, notice: int, status: string}>
     */
    public function candidates(int $recallMonths, CarbonImmutable $today): Collection
    {
        // Margen de 3 días: el filtro exacto lo hace evaluate() con addMonthsNoOverflow.
        $cutoff = $today->subMonthsNoOverflow($recallMonths)->addDays(3)->toDateString();

        $patients = Patient::query()
            ->whereNull('archived_at')
            ->whereNotNull('last_visit_on')
            ->where('last_visit_on', '<=', $cutoff)
            ->orderBy('last_visit_on')
            ->limit(self::LIMIT)
            ->get();

        $times = ContactLog::query()
            ->whereIn('patient_id', $patients->modelKeys())
            ->where('template_key', 'like', self::TEMPLATE_PREFIX.'%')
            ->get(['patient_id', 'contacted_at'])
            ->groupBy('patient_id')
            ->map(fn (Collection $logs) => $logs->pluck('contacted_at'));

        return $patients
            ->map(fn (Patient $patient) => $this->evaluate(
                $patient,
                $recallMonths,
                $today,
                $times->get($patient->id, collect()),
            ))
            ->filter()
            ->values();
    }

    /** Cantidad de pacientes "Por contactar" (mismo criterio que la pestaña de /seguimiento). */
    public function dueCount(): int
    {
        return $this->candidates($this->clinicMonths(), ClinicClock::today())
            ->where('status', 'due')
            ->count();
    }
}

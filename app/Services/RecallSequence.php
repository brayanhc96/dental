<?php

namespace App\Services;

use App\Models\ContactLog;
use App\Models\Patient;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Secuencia de seguimiento 0 / 20 / 65 días (CRM, F1-CRM).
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

    /**
     * @return array{patient: Patient, due_on: CarbonImmutable, days_overdue: int, notices_sent: int, notice: int, status: string}|null
     *                                                                                                                                  status: due (toca avisar), waiting (aún no), exhausted (reactivar)
     */
    public function evaluate(Patient $patient, int $recallMonths, CarbonImmutable $today): ?array
    {
        if ($patient->last_visit_on === null) {
            return null;
        }

        $base = CarbonImmutable::parse((string) $patient->last_visit_on, ClinicClock::timezone());
        $dueOn = $base->addMonthsNoOverflow($recallMonths);
        $daysOverdue = (int) $dueOn->diffInDays($today, false);

        $noticesSent = ContactLog::query()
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

    /**
     * Pacientes con vencimiento alcanzado o secuencia agotada. Límite de 300 filas.
     *
     * @return Collection<int, array{patient: Patient, due_on: CarbonImmutable, days_overdue: int, notices_sent: int, notice: int, status: string}>
     */
    public function candidates(int $recallMonths, CarbonImmutable $today): Collection
    {
        // Margen de 3 días: el filtro exacto lo hace evaluate() con addMonthsNoOverflow.
        $cutoff = $today->subMonthsNoOverflow($recallMonths)->addDays(3)->toDateString();

        return Patient::query()
            ->whereNull('archived_at')
            ->whereNotNull('last_visit_on')
            ->where('last_visit_on', '<=', $cutoff)
            ->orderBy('last_visit_on')
            ->limit(300)
            ->get()
            ->map(fn (Patient $patient) => $this->evaluate($patient, $recallMonths, $today))
            ->filter()
            ->values();
    }
}

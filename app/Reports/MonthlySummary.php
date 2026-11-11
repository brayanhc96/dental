<?php

namespace App\Reports;

use App\Enums\AppointmentStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\QuoteStatus;
use App\Enums\TreatmentItemStatus;
use App\Models\Appointment;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Quote;
use App\Models\Recall;
use App\Models\RecallContactAttempt;
use App\Models\Service;
use App\Models\TreatmentPlanItem;
use App\Models\User;
use App\Support\ClinicClock;
use Illuminate\Support\Facades\DB;

/**
 * Tablero de reportes (F1-REP / brief reports). Una sola fuente para pantalla y exportación.
 * Rangos en fechas de Lima; fin exclusivo al día siguiente de "hasta".
 */
final class MonthlySummary
{
    /**
     * @return array{
     *   from: string,
     *   to: string,
     *   dentist_id: ?int,
     *   income: ?array{total: string, count: int, by_method: list<array{method: string, label: string, total: string, count: int}>},
     *   debt: ?array{total: string, patients: int},
     *   appointments: list<array{status: string, count: int}>,
     *   agenda: array{total: int, attended: int, no_show: int, cancelled: int, occupancy_pct: ?int},
     *   quotes: array{sent: int, accepted: int, conversion_pct: ?float},
     *   treatments: array{
     *     by_service: list<array{label: string, count: int}>,
     *     by_dentist: list<array{label: string, count: int}>,
     *   },
     *   patients: array{new: int, returning: int},
     *   recalls: array{contacted: int, scheduled: int},
     * }
     */
    public function run(
        string $from,
        string $to,
        bool $withIncome,
        bool $withDebt,
        ?int $dentistId,
        ?User $viewer = null,
    ): array {
        $start = ClinicClock::fromLocal($from, '00:00');
        $end = ClinicClock::fromLocal($to, '00:00')->addDay();

        $appointmentBase = Appointment::query()->whereBetween('starts_at', [$start, $end]);
        if ($viewer) {
            $appointmentBase->visibleTo($viewer);
        }
        if ($dentistId) {
            $appointmentBase->where('dentist_id', $dentistId);
        }

        $income = null;
        if ($withIncome) {
            $payments = Payment::query()
                ->where('status', PaymentStatus::Valid->value)
                ->whereBetween('paid_at', [$start, $end]);

            if ($dentistId) {
                $payments->where('received_by', $dentistId);
            }

            $methodRows = $payments->clone()
                ->selectRaw('method, COUNT(*) as total_count, SUM(amount) as total_amount')
                ->groupBy('method')
                ->toBase()
                ->get();

            $byMethod = [];
            foreach ($methodRows as $row) {
                $method = PaymentMethod::tryFrom((string) $row->method);
                $byMethod[] = [
                    'method' => (string) $row->method,
                    'label' => $method?->label() ?? (string) $row->method,
                    'total' => (string) $row->total_amount,
                    'count' => (int) $row->total_count,
                ];
            }

            usort($byMethod, fn (array $a, array $b) => strcmp($b['total'], $a['total']));

            $income = [
                'total' => (string) $payments->clone()->sum('amount'),
                'count' => $payments->clone()->count(),
                'by_method' => $byMethod,
            ];
        }

        $debt = $withDebt ? $this->clinicDebtOutstanding() : null;

        $statusRows = $appointmentBase->clone()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->toBase()
            ->get();

        $appointments = [];
        $agendaCounts = [
            'total' => 0,
            'attended' => 0,
            'no_show' => 0,
            'cancelled' => 0,
        ];

        foreach ($statusRows as $row) {
            $status = AppointmentStatus::tryFrom((string) $row->status);
            $count = (int) $row->total;
            $appointments[] = [
                'status' => $status?->label() ?? (string) $row->status,
                'count' => $count,
            ];
            $agendaCounts['total'] += $count;
            if ($status === AppointmentStatus::Completed) {
                $agendaCounts['attended'] += $count;
            } elseif ($status === AppointmentStatus::NoShow) {
                $agendaCounts['no_show'] += $count;
            } elseif ($status === AppointmentStatus::Cancelled) {
                $agendaCounts['cancelled'] += $count;
            }
        }

        $occupancyDenom = $agendaCounts['attended'] + $agendaCounts['no_show'] + $agendaCounts['cancelled'];
        $occupancyPct = $occupancyDenom > 0
          ? (int) round(100 * $agendaCounts['attended'] / $occupancyDenom)
          : null;

        $quotesSent = Quote::query()->whereBetween('sent_at', [$start, $end])->count();
        $quotesAccepted = Quote::query()->whereBetween('accepted_at', [$start, $end])->count();
        $conversionPct = $quotesSent > 0 ? round(100 * $quotesAccepted / $quotesSent, 1) : null;

        $treatments = $this->treatments($start, $end, $dentistId, $viewer);
        $patients = $this->patientMix($start, $end, $dentistId, $viewer);
        $recalls = $this->recalls($start, $end, $dentistId);

        return [
            'from' => $from,
            'to' => $to,
            'dentist_id' => $dentistId,
            'income' => $income,
            'debt' => $debt,
            'appointments' => $appointments,
            'agenda' => [
                'total' => $agendaCounts['total'],
                'attended' => $agendaCounts['attended'],
                'no_show' => $agendaCounts['no_show'],
                'cancelled' => $agendaCounts['cancelled'],
                'occupancy_pct' => $occupancyPct,
            ],
            'quotes' => [
                'sent' => $quotesSent,
                'accepted' => $quotesAccepted,
                'conversion_pct' => $conversionPct,
            ],
            'treatments' => $treatments,
            'patients' => $patients,
            'recalls' => $recalls,
        ];
    }

    /** @return array{total: string, patients: int} */
    private function clinicDebtOutstanding(): array
    {
        $allocSub = PaymentAllocation::query()
            ->selectRaw('quote_id, SUM(amount) as paid')
            ->whereNotNull('quote_id')
            ->groupBy('quote_id');

        $rows = DB::table('quotes as q')
            ->selectRaw(
                'q.patient_id, SUM(GREATEST(q.total - COALESCE(pa.paid, 0), 0)) as balance'
            )
            ->leftJoinSub($allocSub, 'pa', 'pa.quote_id', '=', 'q.id')
            ->where('q.status', QuoteStatus::Accepted->value)
            ->groupBy('q.patient_id')
            ->havingRaw('balance > 0')
            ->get();

        $total = '0';
        foreach ($rows as $row) {
            $total = bcadd($total, (string) $row->balance, 2);
        }

        return [
            'total' => $total,
            'patients' => $rows->count(),
        ];
    }

    /**
     * @return array{
     *   by_service: list<array{label: string, count: int}>,
     *   by_dentist: list<array{label: string, count: int}>,
     * }
     */
    private function treatments($start, $end, ?int $dentistId, ?User $viewer): array
    {
        $apptQuery = Appointment::query()
            ->where('status', AppointmentStatus::Completed->value)
            ->whereBetween('starts_at', [$start, $end])
            ->whereNotNull('service_id');

        if ($viewer) {
            $apptQuery->visibleTo($viewer);
        }
        if ($dentistId) {
            $apptQuery->where('dentist_id', $dentistId);
        }

        $byServiceAppt = $apptQuery->clone()
            ->selectRaw('service_id, COUNT(*) as total')
            ->groupBy('service_id')
            ->pluck('total', 'service_id');

        $itemsQuery = TreatmentPlanItem::query()
            ->where('status', TreatmentItemStatus::Done->value)
            ->whereBetween('updated_at', [$start, $end])
            ->whereNotNull('service_id');

        if ($dentistId) {
            $itemsQuery->whereRaw('0 = 1');
        }

        $byServiceItems = $itemsQuery->clone()
            ->selectRaw('service_id, COUNT(*) as total')
            ->groupBy('service_id')
            ->pluck('total', 'service_id');

        $serviceIds = $byServiceAppt->keys()->merge($byServiceItems->keys())->unique()->values();
        $names = Service::query()->whereIn('id', $serviceIds)->pluck('name', 'id');

        $byService = [];
        foreach ($serviceIds as $id) {
            $count = (int) $byServiceAppt->get($id, 0) + (int) $byServiceItems->get($id, 0);
            if ($count === 0) {
                continue;
            }
            $byService[] = [
                'label' => (string) ($names[$id] ?? 'Servicio #'.$id),
                'count' => $count,
            ];
        }
        usort($byService, fn (array $a, array $b) => $b['count'] <=> $a['count']);

        $byDentistRows = $apptQuery->clone()
            ->selectRaw('dentist_id, COUNT(*) as total')
            ->groupBy('dentist_id')
            ->orderByDesc('total')
            ->toBase()
            ->get();

        $dentistIds = $byDentistRows->pluck('dentist_id');
        $dentistNames = User::query()->whereIn('id', $dentistIds)->pluck('name', 'id');

        $byDentist = [];
        foreach ($byDentistRows as $row) {
            $byDentist[] = [
                'label' => (string) ($dentistNames[$row->dentist_id] ?? 'Profesional #'.$row->dentist_id),
                'count' => (int) $row->total,
            ];
        }

        return ['by_service' => $byService, 'by_dentist' => $byDentist];
    }

    /** @return array{new: int, returning: int} */
    private function patientMix($start, $end, ?int $dentistId, ?User $viewer): array
    {
        $inPeriod = Appointment::query()
            ->where('status', AppointmentStatus::Completed->value)
            ->whereBetween('starts_at', [$start, $end]);

        if ($viewer) {
            $inPeriod->visibleTo($viewer);
        }
        if ($dentistId) {
            $inPeriod->where('dentist_id', $dentistId);
        }

        $patientIds = $inPeriod->clone()->distinct()->pluck('patient_id');
        if ($patientIds->isEmpty()) {
            return ['new' => 0, 'returning' => 0];
        }

        $prior = Appointment::query()
            ->where('status', AppointmentStatus::Completed->value)
            ->where('starts_at', '<', $start)
            ->whereIn('patient_id', $patientIds);

        if ($viewer) {
            $prior->visibleTo($viewer);
        }
        if ($dentistId) {
            $prior->where('dentist_id', $dentistId);
        }

        $returningIds = $prior->clone()->distinct()->pluck('patient_id');
        $returning = $inPeriod->clone()->whereIn('patient_id', $returningIds)->distinct()->count('patient_id');
        $allInPeriod = $patientIds->count();
        $new = max(0, $allInPeriod - $returning);

        return ['new' => $new, 'returning' => $returning];
    }

    /** @return array{contacted: int, scheduled: int} */
    private function recalls($start, $end, ?int $dentistId): array
    {
        $contacted = RecallContactAttempt::query()
            ->whereBetween('created_at', [$start, $end])
            ->when($dentistId, function ($query) use ($dentistId) {
                $query->whereHas('recall', fn ($q) => $q->where('assigned_professional_id', $dentistId));
            })
            ->count();

        $scheduled = Recall::query()
            ->whereNotNull('linked_appointment_id')
            ->whereHas('linkedAppointment', fn ($q) => $q->whereBetween('created_at', [$start, $end]))
            ->when($dentistId, fn ($q) => $q->where('assigned_professional_id', $dentistId))
            ->count();

        return ['contacted' => $contacted, 'scheduled' => $scheduled];
    }
}

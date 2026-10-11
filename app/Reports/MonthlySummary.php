<?php

namespace App\Reports;

use App\Enums\AppointmentStatus;
use App\Enums\PaymentStatus;
use App\Models\Appointment;
use App\Models\Payment;
use App\Models\Quote;
use App\Support\ClinicClock;

/**
 * Resumen de reportes básicos (F1-REP). Una sola fuente para la pantalla y el CSV.
 * Rangos en fechas de Lima, fin exclusivo al día siguiente de "hasta".
 */
final class MonthlySummary
{
    /**
     * @return array{from: string, to: string, income: ?array{total: string, count: int}, appointments: list<array{status: string, count: int}>, quotes: array{sent: int, accepted: int}}
     */
    public function run(string $from, string $to, bool $withIncome): array
    {
        $start = ClinicClock::fromLocal($from, '00:00');
        $end = ClinicClock::fromLocal($to, '00:00')->addDay();

        $income = null;
        if ($withIncome) {
            $payments = Payment::query()
                ->where('status', PaymentStatus::Valid->value)
                ->whereBetween('paid_at', [$start, $end]);

            $income = [
                'total' => (string) $payments->clone()->sum('amount'),
                'count' => $payments->clone()->count(),
            ];
        }

        $rows = Appointment::query()
            ->whereBetween('starts_at', [$start, $end])
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->toBase()
            ->get();

        $appointments = [];
        foreach ($rows as $row) {
            $appointments[] = [
                'status' => AppointmentStatus::tryFrom((string) $row->status)?->label() ?? (string) $row->status,
                'count' => (int) $row->total,
            ];
        }

        return [
            'from' => $from,
            'to' => $to,
            'income' => $income,
            'appointments' => $appointments,
            'quotes' => [
                'sent' => Quote::query()->whereBetween('sent_at', [$start, $end])->count(),
                'accepted' => Quote::query()->whereBetween('accepted_at', [$start, $end])->count(),
            ],
        ];
    }
}

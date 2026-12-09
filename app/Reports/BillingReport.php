<?php

namespace App\Reports;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\QuoteStatus;
use App\Models\Payment;
use App\Models\Quote;
use App\Support\ClinicClock;

/**
 * Reporte de cobros (familia `reports.billing.read` de DentalPin) y saldos por cobrar
 * (familia `reports.financial.read`).
 *
 * No hay facturas electrónicas todavía (SUNAT sin OSE/PSE): el eje de cobro sale de `payments`.
 * «Por cobrar» es una ADAPTACIÓN: DentalPin envejece facturas por vencimiento; aquí se envejece el
 * saldo de presupuestos aprobados (total − pagado) desde su fecha de aprobación, con los mismos tramos.
 */
final class BillingReport
{
    /** Tramos de antigüedad de la referencia (días). */
    public const AGING_BUCKETS = [
        ['0-30', 0, 30],
        ['31-60', 31, 60],
        ['61-90', 61, 90],
        ['90+', 91, null],
    ];

    /**
     * @return array{summary: array{total: string, count: int, average: string, voided_total: string, voided_count: int}, by_method: list<array{method: string, label: string, total: string, count: int}>, by_month: list<array{month: string, total: string, count: int}>}
     */
    public function collections(ReportRange $range): array
    {
        $base = Payment::query()->where('paid_at', '>=', $range->start)->where('paid_at', '<', $range->end);

        $valid = (clone $base)->where('status', PaymentStatus::Valid->value)
            ->selectRaw('COUNT(*) as n, COALESCE(SUM(amount), 0) as total, COALESCE(ROUND(SUM(amount) / NULLIF(COUNT(*), 0), 2), 0) as average')
            ->toBase()->first();

        $voided = (clone $base)->where('status', PaymentStatus::Voided->value)
            ->selectRaw('COUNT(*) as n, COALESCE(SUM(amount), 0) as total')
            ->toBase()->first();

        $byMethod = [];
        $rows = (clone $base)->where('status', PaymentStatus::Valid->value)
            ->selectRaw('method, COUNT(*) as n, SUM(amount) as total')
            ->groupBy('method')->orderByDesc('total')->toBase()->get();
        foreach ($rows as $row) {
            $byMethod[] = [
                'method' => (string) $row->method,
                'label' => PaymentMethod::tryFrom((string) $row->method)?->label() ?? (string) $row->method,
                'total' => self::money($row->total),
                'count' => (int) $row->n,
            ];
        }

        $month = 'DATE_FORMAT('.ReportRange::local('paid_at').", '%Y-%m')";
        $byMonth = [];
        $rows = (clone $base)->where('status', PaymentStatus::Valid->value)
            ->selectRaw("$month as ym, COUNT(*) as n, SUM(amount) as total")
            ->groupByRaw($month)->orderByRaw($month)->toBase()->get();
        foreach ($rows as $row) {
            $byMonth[] = ['month' => (string) $row->ym, 'total' => self::money($row->total), 'count' => (int) $row->n];
        }

        return [
            'summary' => [
                'total' => self::money($valid->total ?? 0),
                'count' => (int) ($valid->n ?? 0),
                'average' => self::money($valid->average ?? 0),
                'voided_total' => self::money($voided->total ?? 0),
                'voided_count' => (int) ($voided->n ?? 0),
            ],
            'by_method' => $byMethod,
            'by_month' => $byMonth,
        ];
    }

    /**
     * Foto de hoy (no depende del rango, como el «aging» de la referencia).
     *
     * @return array{total: string, count: int, patient_count: int, buckets: list<array{label: string, total: string, count: int, patient_count: int}>, rows: list<array{id: int, number: string, patient: string, patient_id: int, accepted_on: ?string, days: int, balance: string}>}
     */
    public function receivables(int $limit = 200): array
    {
        $today = ClinicClock::today();
        $quotes = Quote::query()
            ->with('patient:id,first_names,paternal_surname,maternal_surname')
            ->where('status', QuoteStatus::Accepted->value)
            ->whereColumn('paid_total', '<', 'total')
            ->get(['id', 'number', 'patient_id', 'total', 'paid_total', 'accepted_at']);

        $buckets = [];
        $patients = [];
        foreach (self::AGING_BUCKETS as [$label]) {
            $buckets[$label] = ['label' => $label, 'cents' => 0, 'count' => 0];
            $patients[$label] = [];
        }

        $rows = [];
        $allPatients = [];
        $totalCents = 0;
        foreach ($quotes as $quote) {
            $balanceCents = self::cents((string) $quote->total) - self::cents((string) $quote->paid_total);
            if ($balanceCents <= 0) {
                continue;
            }
            $acceptedOn = $quote->accepted_at ? ClinicClock::toLocal($quote->accepted_at)->startOfDay() : null;
            $days = $acceptedOn ? max(0, (int) $acceptedOn->diffInDays($today)) : 0;
            $label = self::bucketFor($days);

            $buckets[$label]['cents'] += $balanceCents;
            $buckets[$label]['count']++;
            $patients[$label][$quote->patient_id] = true;
            $allPatients[$quote->patient_id] = true;
            $totalCents += $balanceCents;

            $rows[] = [
                'id' => (int) $quote->id,
                'number' => (string) $quote->number,
                // Paciente eliminado (soft delete) → relación nula: `??` lo cubre.
                'patient' => $quote->patient->full_name ?? '—',
                'patient_id' => (int) $quote->patient_id,
                'accepted_on' => $acceptedOn?->toDateString(),
                'days' => $days,
                'balance' => self::fromCents($balanceCents),
                'cents' => $balanceCents,
            ];
        }

        usort($rows, fn (array $a, array $b) => [$b['days'], $b['cents']] <=> [$a['days'], $a['cents']]);
        $rows = array_map(function (array $row): array {
            unset($row['cents']);

            return $row;
        }, $rows);

        $out = [];
        foreach ($buckets as $label => $bucket) {
            $out[] = [
                'label' => $label,
                'total' => self::fromCents($bucket['cents']),
                'count' => $bucket['count'],
                'patient_count' => count($patients[$label]),
            ];
        }

        return [
            'total' => self::fromCents($totalCents),
            'count' => count($rows),
            'patient_count' => count($allPatients),
            'buckets' => $out,
            'rows' => array_slice($rows, 0, $limit),
        ];
    }

    public static function bucketFor(int $days): string
    {
        foreach (self::AGING_BUCKETS as [$label, $min, $max]) {
            if ($days >= $min && ($max === null || $days <= $max)) {
                return $label;
            }
        }

        return '0-30';
    }

    public static function money(mixed $value): string
    {
        return self::fromCents(self::cents((string) $value));
    }

    /** Céntimos enteros desde un decimal en texto (sin pasar por float). */
    public static function cents(string $value): int
    {
        $value = trim($value) === '' ? '0' : trim($value);
        $negative = str_starts_with($value, '-');
        $value = ltrim($value, '-');
        [$int, $dec] = array_pad(explode('.', $value, 2), 2, '0');
        $dec = substr(str_pad($dec, 2, '0'), 0, 2);
        $cents = (int) $int * 100 + (int) $dec;

        return $negative ? -$cents : $cents;
    }

    public static function fromCents(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $cents = abs($cents);

        return $sign.intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}

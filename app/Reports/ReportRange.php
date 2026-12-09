<?php

namespace App\Reports;

use App\Support\ClinicClock;
use Carbon\CarbonImmutable;

/**
 * Rango de un reporte en fechas de Lima ("desde" y "hasta" incluidos).
 * `start`/`end` son instantes UTC para columnas datetime (fin exclusivo al día siguiente de "hasta").
 */
final class ReportRange
{
    /** Lima no tiene horario de verano: UTC-5 fijo (mismo criterio que media y gastos). */
    public const LIMA_SHIFT = 'INTERVAL 5 HOUR';

    private function __construct(
        public readonly string $from,
        public readonly string $to,
        public readonly CarbonImmutable $start,
        public readonly CarbonImmutable $end,
    ) {}

    public static function error(string $from, string $to): ?string
    {
        foreach ([$from, $to] as $value) {
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                return 'Las fechas no son válidas.';
            }
            [$y, $m, $d] = array_map('intval', explode('-', $value));
            if (! checkdate($m, $d, $y)) {
                return 'Las fechas no son válidas.';
            }
        }

        if ($from > $to) {
            return 'La fecha "desde" es posterior a "hasta".';
        }

        return null;
    }

    public static function make(string $from, string $to): self
    {
        if (self::error($from, $to) !== null) {
            throw new \InvalidArgumentException('Rango de fechas inválido.');
        }

        return new self(
            $from,
            $to,
            ClinicClock::fromLocal($from, '00:00'),
            ClinicClock::fromLocal($to, '00:00')->addDay(),
        );
    }

    /** Expresión SQL de una columna datetime (UTC) pasada a hora de Lima. */
    public static function local(string $column): string
    {
        return 'DATE_SUB('.$column.', '.self::LIMA_SHIFT.')';
    }

    /** Porcentaje 0-100 con un decimal; 0 si no hay base (como la referencia). */
    public static function rate(int $part, int $base): float
    {
        return $base > 0 ? round($part / $base * 100, 1) : 0.0;
    }
}

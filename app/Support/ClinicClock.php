<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Hora del consultorio. La BD guarda DATETIME en UTC; se muestra y se razona en la zona de la clínica.
 * Las fechas puras (DATE) nunca pasan por aquí.
 */
final class ClinicClock
{
    public static function timezone(): string
    {
        return config('clinic.timezone');
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::timezone());
    }

    /** Fecha de hoy en Lima, a las 00:00 (base de fechas puras: emisión, validez, recalls). */
    public static function today(): CarbonImmutable
    {
        return self::now()->startOfDay();
    }

    public static function toLocal(CarbonInterface|string $utc): CarbonImmutable
    {
        return CarbonImmutable::parse($utc, 'UTC')->setTimezone(self::timezone());
    }

    /** Fecha + hora escritas en Lima → instante en UTC para guardar. */
    public static function fromLocal(string $ymd, string $hi): CarbonImmutable
    {
        return CarbonImmutable::parse("$ymd $hi", self::timezone())->utc();
    }

    public static function localDate(CarbonInterface|string $utc): string
    {
        return self::toLocal($utc)->format('Y-m-d');
    }
}

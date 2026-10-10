<?php

use App\Support\ClinicClock;
use App\Support\Money;
use App\Support\MoneyFormatter;
use Carbon\CarbonInterface;

/** Fecha pura (DATE): sin conversión de zona. */
function fmt_date(CarbonInterface|string|null $date): string
{
    if ($date === null || $date === '') {
        return '';
    }

    return $date instanceof CarbonInterface ? $date->format('d/m/Y') : date_create_immutable(substr($date, 0, 10))->format('d/m/Y');
}

/** Instante UTC mostrado en la hora del consultorio. */
function fmt_datetime(CarbonInterface|string|null $utc): string
{
    return $utc ? ClinicClock::toLocal($utc)->format('d/m/Y H:i') : '';
}

function fmt_time(CarbonInterface|string|null $utc): string
{
    return $utc ? ClinicClock::toLocal($utc)->format('H:i') : '';
}

function fmt_money(Money|string|int|null $value): string
{
    return $value === null ? '' : MoneyFormatter::format($value);
}

<?php

namespace App\Support;

final class MoneyFormatter
{
    /** "S/ 1,234.50" · "-S/ 5.00". Formato por texto para no pasar por float ni depender de la versión de ICU. */
    public static function format(Money|string|int $value): string
    {
        $money = Money::of($value);
        [$int, $dec] = explode('.', ltrim((string) $money, '-'));

        return ($money->isNegative() ? '-' : '').'S/ '.preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $int).'.'.$dec;
    }
}

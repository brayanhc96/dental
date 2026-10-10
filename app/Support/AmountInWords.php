<?php

namespace App\Support;

use InvalidArgumentException;

/** Importe en letras para comprobantes: "CIENTO OCHO CON 00/100 SOLES". Hasta 999 999 999.99. */
final class AmountInWords
{
    private const UNITS = ['', 'UNO', 'DOS', 'TRES', 'CUATRO', 'CINCO', 'SEIS', 'SIETE', 'OCHO', 'NUEVE',
        'DIEZ', 'ONCE', 'DOCE', 'TRECE', 'CATORCE', 'QUINCE', 'DIECISÉIS', 'DIECISIETE', 'DIECIOCHO', 'DIECINUEVE',
        'VEINTE', 'VEINTIUNO', 'VEINTIDÓS', 'VEINTITRÉS', 'VEINTICUATRO', 'VEINTICINCO', 'VEINTISÉIS', 'VEINTISIETE', 'VEINTIOCHO', 'VEINTINUEVE'];

    private const TENS = [3 => 'TREINTA', 'CUARENTA', 'CINCUENTA', 'SESENTA', 'SETENTA', 'OCHENTA', 'NOVENTA'];

    private const HUNDREDS = [1 => 'CIENTO', 'DOSCIENTOS', 'TRESCIENTOS', 'CUATROCIENTOS', 'QUINIENTOS',
        'SEISCIENTOS', 'SETECIENTOS', 'OCHOCIENTOS', 'NOVECIENTOS'];

    public static function soles(Money|string|int $amount): string
    {
        $money = Money::of($amount);
        if ($money->isNegative() || $money->compareTo('999999999.99') > 0) {
            throw new InvalidArgumentException("Importe fuera de rango: $money");
        }
        [$int, $cents] = explode('.', (string) $money);

        return self::words((int) $int)." CON $cents/100 SOLES";
    }

    private static function words(int $n): string
    {
        if ($n === 0) {
            return 'CERO';
        }
        $millions = intdiv($n, 1_000_000);
        $thousands = intdiv($n % 1_000_000, 1000);
        $rest = $n % 1000;

        return trim(implode(' ', array_filter([
            match (true) {
                $millions === 0 => '', $millions === 1 => 'UN MILLÓN', default => self::below1000($millions, true).' MILLONES'
            },
            match (true) {
                $thousands === 0 => '', $thousands === 1 => 'MIL', default => self::below1000($thousands, true).' MIL'
            },
            self::below1000($rest, false),
        ])));
    }

    /** $apocope: "VEINTIÚN MIL", "CIENTO UN MILLONES" (uno → un delante de mil/millones). */
    private static function below1000(int $n, bool $apocope): string
    {
        if ($n === 100) {
            return 'CIEN';
        }
        $h = intdiv($n, 100);
        $r = $n % 100;
        $tail = match (true) {
            $r < 30 => self::UNITS[$r],
            default => self::TENS[intdiv($r, 10)].($r % 10 ? ' Y '.self::UNITS[$r % 10] : ''),
        };
        if ($apocope) {
            $tail = preg_replace(['/VEINTIUNO$/', '/UNO$/'], ['VEINTIÚN', 'UN'], $tail);
        }

        return trim(($h ? self::HUNDREDS[$h].' ' : '').$tail);
    }
}

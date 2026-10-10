<?php

use App\Support\AmountInWords;
use App\Support\ClinicClock;
use App\Support\Money;
use Carbon\Carbon;

afterEach(fn () => Carbon::setTestNow());

it('usa la fecha de Lima aunque en UTC ya sea mañana', function () {
    Carbon::setTestNow('2026-10-10 04:30:00 UTC'); // 23:30 del 9-oct en Lima

    expect(ClinicClock::today()->format('Y-m-d'))->toBe('2026-10-09')
        ->and(ClinicClock::localDate('2026-10-10 04:30:00'))->toBe('2026-10-09');
});

it('convierte hora local de Lima a UTC', function () {
    expect(ClinicClock::fromLocal('2026-10-12', '10:00')->format('Y-m-d H:i:s e'))->toBe('2026-10-12 15:00:00 UTC');
});

it('suma y divide dinero sin errores de coma flotante', function () {
    expect((string) Money::of('0.10')->plus('0.20'))->toBe('0.30')
        ->and((string) Money::of(100)->dividedBy('1.18'))->toBe('84.75')
        ->and((string) Money::of('15.00')->multipliedBy(3))->toBe('45.00')
        ->and((string) Money::of('0.005'))->toBe('0.01');
});

it('formatea soles', function () {
    expect(fmt_money('1234.5'))->toBe('S/ 1,234.50')
        ->and(fmt_money('-5'))->toBe('-S/ 5.00')
        ->and(fmt_money('0'))->toBe('S/ 0.00')
        ->and(fmt_money('1234567.89'))->toBe('S/ 1,234,567.89')
        ->and(fmt_money(null))->toBe('');
});

it('escribe importes en letras', function (string $amount, string $words) {
    expect(AmountInWords::soles($amount))->toBe($words);
})->with([
    ['108.00', 'CIENTO OCHO CON 00/100 SOLES'],
    ['1550.50', 'MIL QUINIENTOS CINCUENTA CON 50/100 SOLES'],
    ['0.99', 'CERO CON 99/100 SOLES'],
    ['1000000.00', 'UN MILLÓN CON 00/100 SOLES'],
    ['100.00', 'CIEN CON 00/100 SOLES'],
    ['21000.00', 'VEINTIÚN MIL CON 00/100 SOLES'],
    ['121.00', 'CIENTO VEINTIUNO CON 00/100 SOLES'],
    ['2501001.00', 'DOS MILLONES QUINIENTOS UN MIL UNO CON 00/100 SOLES'],
    ['999999999.99', 'NOVECIENTOS NOVENTA Y NUEVE MILLONES NOVECIENTOS NOVENTA Y NUEVE MIL NOVECIENTOS NOVENTA Y NUEVE CON 99/100 SOLES'],
]);

it('muestra fechas puras sin cambiar de día', function () {
    expect(fmt_date('2026-10-09'))->toBe('09/10/2026')
        ->and(fmt_datetime('2026-10-10 04:30:00'))->toBe('09/10/2026 23:30')
        ->and(fmt_time('2026-10-12 15:00:00'))->toBe('10:00');
});

<?php

use App\Enums\PaymentMethod;
use App\Enums\UserRole;
use App\Exceptions\DomainRuleException;
use App\Models\Patient;
use App\Models\Quote;
use App\Models\Room;
use App\Models\User;
use App\Services\CashSessionService;
use App\Services\PatientBalance;
use App\Services\PaymentService;
use App\Support\ClinicClock;
use Database\Seeders\ClinicScheduleSeeder;
use Database\Seeders\Permissions\CashPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CashPermissionsSeeder::class);
    $this->seed(ClinicScheduleSeeder::class);
});

function cashierUser(): User
{
    $user = User::factory()->create();
    $user->assignRole(UserRole::Receptionist->value);

    return $user;
}

function openCashSession(User $user, string $opening = '100.00'): void
{
    $room = Room::query()->firstOrFail();
    app(CashSessionService::class)->open($room, $opening, $user);
}

test('cobro parcial deja saldo y sin anticipo (D5)', function () {
    $user = cashierUser();
    $this->actingAs($user);
    openCashSession($user);

    $patient = Patient::factory()->create();
    $quote = Quote::factory()->accepted('108.00')->create(['patient_id' => $patient->id]);
    $payments = app(PaymentService::class);
    $balances = app(PatientBalance::class);

    $room = Room::query()->firstOrFail();
    $session = app(CashSessionService::class)->findOpenForUserAndRoom($user, $room);

    $payments->register([
        'patient_id' => $patient->id,
        'amount' => '50.00',
        'method' => PaymentMethod::Cash,
        'cash_session_id' => $session?->id,
        'paid_date' => ClinicClock::today()->toDateString(),
    ], [['quote_id' => $quote->id, 'amount' => '50.00']]);

    expect((string) $balances->owed($patient))->toBe('58.00')
        ->and((string) $balances->credit($patient))->toBe('0.00');
});

test('cobro con excedente genera saldo a favor y se puede imputar', function () {
    $user = cashierUser();
    $this->actingAs($user);
    openCashSession($user);

    $patient = Patient::factory()->create();
    $quoteA = Quote::factory()->accepted('108.00')->create(['patient_id' => $patient->id]);
    $quoteB = Quote::factory()->accepted('50.00')->create(['patient_id' => $patient->id]);
    $payments = app(PaymentService::class);
    $balances = app(PatientBalance::class);
    $room = Room::query()->firstOrFail();
    $session = app(CashSessionService::class)->findOpenForUserAndRoom($user, $room);

    $payments->register([
        'patient_id' => $patient->id,
        'amount' => '200.00',
        'method' => PaymentMethod::Yape,
        'reference' => 'OP-123456',
        'paid_date' => ClinicClock::today()->toDateString(),
    ], [['quote_id' => $quoteA->id, 'amount' => '108.00']]);

    expect((string) $balances->credit($patient))->toBe('92.00');

    $payments->allocateCredit($patient, $quoteB, '50.00');

    expect((string) $balances->credit($patient))->toBe('42.00')
        ->and((string) $balances->owed($patient))->toBe('0.00');
});

test('rechaza yape sin operación y efectivo sin caja', function () {
    $user = cashierUser();
    $this->actingAs($user);
    $patient = Patient::factory()->create();
    $payments = app(PaymentService::class);

    expect(fn () => $payments->register([
        'patient_id' => $patient->id,
        'amount' => '10.00',
        'method' => PaymentMethod::Yape,
        'paid_date' => ClinicClock::today()->toDateString(),
    ]))->toThrow(DomainRuleException::class, 'Ingresa el número de operación.');

    expect(fn () => $payments->register([
        'patient_id' => $patient->id,
        'amount' => '10.00',
        'method' => PaymentMethod::Cash,
        'paid_date' => ClinicClock::today()->toDateString(),
    ]))->toThrow(DomainRuleException::class, 'Abre la caja del día antes de registrar cobros en efectivo.');
});

test('cierre de caja calcula diferencia', function () {
    $user = cashierUser();
    $this->actingAs($user);
    $room = Room::query()->firstOrFail();
    $cash = app(CashSessionService::class);
    $session = $cash->open($room, '100.00', $user);

    $patient = Patient::factory()->create();
    app(PaymentService::class)->register([
        'patient_id' => $patient->id,
        'amount' => '250.00',
        'method' => PaymentMethod::Cash,
        'cash_session_id' => $session->id,
        'paid_date' => ClinicClock::today()->toDateString(),
    ], []);

    $closed = $cash->close($session, '340.00');

    expect((string) $closed->expected_cash)->toBe('350.00')
        ->and((string) $closed->difference)->toBe('-10.00');
});

test('no permite dos cajas abiertas en el mismo sillón', function () {
    $user = cashierUser();
    $this->actingAs($user);
    $room = Room::query()->firstOrFail();
    $cash = app(CashSessionService::class);
    $cash->open($room, '0.00', $user);

    expect(fn () => $cash->open($room, '0.00', $user))
        ->toThrow(DomainRuleException::class, 'Ya tienes una caja abierta en este sillón.');
});

test('rechaza dos filas al mismo presupuesto en un cobro', function () {
    $user = cashierUser();
    $this->actingAs($user);
    openCashSession($user);

    $patient = Patient::factory()->create();
    $quote = Quote::factory()->accepted('108.00')->create(['patient_id' => $patient->id]);
    $payments = app(PaymentService::class);
    $session = app(CashSessionService::class)->findOpenForUserAndRoom($user, Room::query()->firstOrFail());

    expect(fn () => $payments->register([
        'patient_id' => $patient->id,
        'amount' => '200.00',
        'method' => PaymentMethod::Cash,
        'cash_session_id' => $session?->id,
        'paid_date' => ClinicClock::today()->toDateString(),
    ], [
        ['quote_id' => $quote->id, 'amount' => '100.00'],
        ['quote_id' => $quote->id, 'amount' => '100.00'],
    ]))->toThrow(DomainRuleException::class, 'No repitas el mismo presupuesto en la asignación.');
});

test('anular cobro restaura saldos', function () {
    $admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->actingAs($admin);
    openCashSession($admin);

    $patient = Patient::factory()->create();
    $quote = Quote::factory()->accepted('108.00')->create(['patient_id' => $patient->id]);
    $payments = app(PaymentService::class);
    $balances = app(PatientBalance::class);
    $session = app(CashSessionService::class)->findOpenForUserAndRoom($admin, Room::query()->firstOrFail());

    $payment = $payments->register([
        'patient_id' => $patient->id,
        'amount' => '50.00',
        'method' => PaymentMethod::Cash,
        'cash_session_id' => $session?->id,
        'paid_date' => ClinicClock::today()->toDateString(),
    ], [['quote_id' => $quote->id, 'amount' => '50.00']]);

    $payments->void($payment, 'Error de caja');

    expect((string) $balances->owed($patient))->toBe('108.00')
        ->and($payment->fresh()->status->value)->toBe('voided');
});

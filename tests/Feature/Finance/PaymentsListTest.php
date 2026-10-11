<?php

use App\Enums\PaymentMethod;
use App\Enums\UserRole;
use App\Models\Clinic;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\User;
use App\Services\PaymentService;
use App\Support\ClinicClock;
use Database\Seeders\Permissions\CashPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CashPermissionsSeeder::class);

    $this->reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);
    $this->patient = Patient::factory()->create(['paternal_surname' => 'Llerena', 'first_names' => 'Marta']);

    $this->actingAs($this->reception);
    $this->yape = app(PaymentService::class)->register([
        'patient_id' => $this->patient->id,
        'amount' => '80.00',
        'method' => PaymentMethod::Yape,
        'reference' => 'OP-100200',
        'paid_date' => ClinicClock::today()->toDateString(),
    ]);
});

test('recepción ve el listado de cobros con el total vigente', function () {
    $this->get(route('payments.index'))
        ->assertOk()
        ->assertSee($this->yape->number)
        ->assertSee('Llerena')
        ->assertSee('S/ 80.00');
});

test('filtra por método y por paciente', function () {
    Volt::test('pages.payments.index')
        ->set('method', PaymentMethod::Cash->value)
        ->assertDontSee($this->yape->number);

    Volt::test('pages.payments.index')
        ->set('patient', 'Llerena')
        ->assertSee($this->yape->number);

    Volt::test('pages.payments.index')
        ->set('patient', 'NoExiste Persona')
        ->assertSee('No hay cobros con estos filtros');
});

test('una fecha desde posterior a hasta muestra un error claro', function () {
    Volt::test('pages.payments.index')
        ->set('from', '2026-10-20')
        ->set('to', '2026-10-01')
        ->assertSee('La fecha «desde» es posterior a «hasta».');
});

test('el asistente no ve el listado de cobros', function () {
    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);
    $this->actingAs($assistant);

    $this->get(route('payments.index'))->assertForbidden();
});

test('el listado no muestra cobros de otra clínica', function () {
    $other = Clinic::query()->create(['trade_name' => 'Remota']);
    $foreignPatient = Patient::factory()->create(['clinic_id' => $other->id, 'paternal_surname' => 'Ajena']);

    $foreign = (new Payment)->forceFill([
        'clinic_id' => $other->id,
        'number' => 'RC-OTRA-000001',
        'patient_id' => $foreignPatient->id,
        'amount' => '999.00',
        'method' => PaymentMethod::Yape->value,
        'reference' => 'OP-999999',
        'paid_at' => now(),
        'status' => 'valid',
        'received_by' => $this->reception->id,
    ]);
    $foreign->save();

    $this->get(route('payments.index'))
        ->assertOk()
        ->assertDontSee('RC-OTRA-000001')
        ->assertDontSee('Ajena');
});

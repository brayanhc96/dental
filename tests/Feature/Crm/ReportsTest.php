<?php

use App\Enums\PaymentMethod;
use App\Enums\UserRole;
use App\Models\Patient;
use App\Models\User;
use App\Services\PaymentService;
use App\Support\ClinicClock;
use Database\Seeders\Permissions\CashPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CashPermissionsSeeder::class);

    $this->admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);

    $patient = Patient::factory()->create();
    $this->actingAs($this->reception);
    app(PaymentService::class)->register([
        'patient_id' => $patient->id,
        'amount' => '120.50',
        'method' => PaymentMethod::Yape,
        'reference' => 'OP-REP-1',
        'paid_date' => ClinicClock::today()->toDateString(),
    ]);

    $this->range = [
        'desde' => ClinicClock::today()->startOfMonth()->toDateString(),
        'hasta' => ClinicClock::today()->toDateString(),
    ];
});

test('el administrador ve ingresos del período en reportes', function () {
    $this->actingAs($this->admin);

    Volt::test('pages.reports.index')
        ->set('from', $this->range['desde'])
        ->set('to', $this->range['hasta'])
        ->assertSee('S/ 120.50')
        ->assertSee('1 cobros vigentes');
});

test('odontólogo y recepción no acceden a reportes', function (UserRole $role) {
    $user = User::factory()->create()->assignRole($role->value);

    $this->actingAs($user)->get(route('reports.index'))->assertForbidden();
    $this->actingAs($user)->get(route('reports.export', $this->range))->assertForbidden();
})->with([UserRole::Dentist, UserRole::Receptionist]);

test('la exportación CSV trae el mismo total que la pantalla', function () {
    $this->actingAs($this->admin);

    $response = $this->get(route('reports.export', $this->range))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

    $csv = $response->streamedContent();
    expect($csv)->toContain('seccion,concepto,valor')
        ->and($csv)->toContain('ingresos,total_vigente,120.50')
        ->and($csv)->toContain('presupuestos,enviados,0');
});

test('reportes rechaza un rango invertido', function () {
    $this->actingAs($this->admin);

    Volt::test('pages.reports.index')
        ->set('from', '2026-10-20')
        ->set('to', '2026-10-01')
        ->assertSee('posterior');
});

<?php

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\PaymentMethod;
use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\User;
use App\Reports\MonthlySummary;
use App\Services\PaymentService;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Database\Seeders\Permissions\CashPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CashPermissionsSeeder::class);

    $this->admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);

    $this->patient = Patient::factory()->create();
    $this->actingAs($this->reception);
    app(PaymentService::class)->register([
        'patient_id' => $this->patient->id,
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

test('el administrador ve el tablero con ingresos por método', function () {
    $this->actingAs($this->admin);

    Volt::test('pages.reports.index')
        ->set('from', $this->range['desde'])
        ->set('to', $this->range['hasta'])
        ->assertSee('S/ 120.50')
        ->assertSee('1 cobros vigentes')
        ->assertSee('Yape')
        ->assertSee('Conversión');
});

test('odontólogo y recepción no acceden a reportes', function (UserRole $role) {
    $user = User::factory()->create()->assignRole($role->value);

    $this->actingAs($user)->get(route('reports.index'))->assertForbidden();
    $this->actingAs($user)->get(route('reports.export', $this->range))->assertForbidden();
})->with([UserRole::Dentist, UserRole::Receptionist]);

test('la exportación CSV y Excel traen el total de ingresos', function () {
    $this->actingAs($this->admin);

    foreach ([route('reports.export', $this->range), route('reports.export.excel', $this->range)] as $url) {
        $csv = $this->get($url)->assertOk()->streamedContent();
        expect($csv)->toContain('ingresos,total_vigente,120.50')
            ->and($csv)->toContain('ingresos_metodo,Yape,120.50');
    }
});

test('reportes rechaza un rango invertido', function () {
    $this->actingAs($this->admin);

    Volt::test('pages.reports.index')
        ->set('from', '2026-10-20')
        ->set('to', '2026-10-01')
        ->assertSee('posterior');
});

test('filtro por profesional limita la agenda', function () {
    $this->actingAs($this->admin);

    $otherDentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $start = CarbonImmutable::parse($this->range['desde'].' 10:00:00', ClinicClock::timezone())->utc();

    foreach ([[$this->dentist, AppointmentStatus::Completed], [$otherDentist, AppointmentStatus::NoShow]] as [$dentist, $status]) {
        Appointment::query()->create([
            'clinic_id' => $dentist->clinic_id,
            'public_code' => strtoupper(substr(bin2hex(random_bytes(4)), 0, 8)),
            'patient_id' => $this->patient->id,
            'dentist_id' => $dentist->id,
            'starts_at' => $start,
            'ends_at' => $start->addHour(),
            'status' => $status,
            'source' => AppointmentSource::Staff,
        ]);
        $start = $start->addHours(3);
    }

    $filtered = app(MonthlySummary::class)->run(
        $this->range['desde'],
        $this->range['hasta'],
        true,
        true,
        (int) $this->dentist->id,
        $this->admin,
    );

    expect($filtered['agenda']['attended'])->toBe(1)
        ->and($filtered['agenda']['no_show'])->toBe(0);

    $all = app(MonthlySummary::class)->run(
        $this->range['desde'],
        $this->range['hasta'],
        true,
        true,
        null,
        $this->admin,
    );

    expect($all['agenda']['no_show'])->toBe(1);
});

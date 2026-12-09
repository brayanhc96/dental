<?php

use App\Enums\Dentition;
use App\Enums\UserRole;
use App\Models\Patient;
use App\Models\User;
use App\Services\OdontogramMinsaPdfService;
use App\Services\OdontogramService;
use Carbon\CarbonImmutable;
use Database\Seeders\CatalogoMinsaSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CatalogoMinsaSeeder::class);

    $this->dentist = User::factory()->create(['cop_number' => '12345'])->assignRole(UserRole::Dentist->value);
    $this->actingAs($this->dentist);
});

test('la ficha del paciente muestra Odontograma PDF apuntando al odontograma vigente', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);
    $chart = app(OdontogramService::class)->openInitial($patient, Dentition::Adult);

    Volt::test('pages.patients.show', ['patient' => $patient])
        ->assertSee('data-testid="ficha-odontograma-pdf"', false)
        ->assertSee(route('patients.odontogram.minsa-pdf', ['patient' => $patient, 'odontogram' => $chart]), false);
});

test('sin odontograma abierto la ficha no muestra el botón PDF', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);

    Volt::test('pages.patients.show', ['patient' => $patient])
        ->assertDontSee('data-testid="ficha-odontograma-pdf"', false);
});

test('recepción no ve el botón PDF en la ficha', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);
    app(OdontogramService::class)->openInitial($patient, Dentition::Adult);

    $reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);

    Volt::actingAs($reception)
        ->test('pages.patients.show', ['patient' => $patient])
        ->assertDontSee('data-testid="ficha-odontograma-pdf"', false);
});

test('el asistente ve el odontograma pero no el enlace Imprimir MINSA', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);
    app(OdontogramService::class)->openInitial($patient, Dentition::Adult);

    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);

    Volt::actingAs($assistant)
        ->test('pages.patients.odontogram', ['patient' => $patient])
        ->assertDontSee('data-testid="imprimir-minsa"', false);
});

test('el PDF lleva datos del paciente, fecha de impresión y colores NTS 188', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-04 23:30', 'America/Lima'));

    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);
    $chart = app(OdontogramService::class)->openInitial($patient, Dentition::Adult);
    app(OdontogramService::class)->recordFinding($chart, [
        'finding_code' => 'lesion_caries',
        'tooth' => 16,
        'surfaces' => ['O'],
        'abbreviation' => 'CE',
    ]);

    $html = view('pdf.odontogram-minsa', app(OdontogramMinsaPdfService::class)->viewData($chart->fresh()))->render();

    expect($html)
        ->toContain(e($patient->full_name))
        ->toContain((string) $patient->clinical_record_number)
        ->toContain('04/12/2026 23:30')
        ->toContain('Pieza 16 (O)')
        ->toContain('CE')
        ->toContain('#c62828')
        ->toContain('#1565c0');

    CarbonImmutable::setTestNow();
});

test('el nombre del archivo incluye la HC y la versión', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);
    $chart = app(OdontogramService::class)->openInitial($patient, Dentition::Adult);

    $response = $this->get(route('patients.odontogram.minsa-pdf', ['patient' => $patient, 'odontogram' => $chart]));

    $response->assertOk();
    expect((string) $response->headers->get('content-disposition'))
        ->toContain('odontograma-minsa-')
        ->toContain('-v'.$chart->version.'.pdf');
});

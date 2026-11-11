<?php

use App\Enums\Dentition;
use App\Enums\UserRole;
use App\Models\Patient;
use App\Models\User;
use App\Services\OdontogramService;
use Database\Seeders\CatalogoMinsaSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CatalogoMinsaSeeder::class);

    $dentist = User::factory()->create(['cop_number' => '12345'])->assignRole(UserRole::Dentist->value);
    $this->actingAs($dentist);
});

test('descarga el PDF MINSA del odontograma mostrado', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);
    $chart = app(OdontogramService::class)->openInitial($patient, Dentition::Adult);
    app(OdontogramService::class)->recordFinding($chart, [
        'finding_code' => 'lesion_caries',
        'tooth' => 16,
        'surfaces' => ['O'],
        'abbreviation' => 'CE',
    ]);

    $response = $this->get(route('patients.odontogram.minsa-pdf', [
        'patient' => $patient,
        'odontogram' => $chart,
    ]));

    $response->assertOk();
    $response->assertHeader('content-type', 'application/pdf');
    expect(strlen((string) $response->getContent()))->toBeGreaterThan(500);

    $this->assertDatabaseHas('audit_logs', [
        'action' => 'clinical_record.viewed',
        'auditable_type' => $chart->getMorphClass(),
        'auditable_id' => $chart->id,
    ]);
});

test('el asistente no ve el enlace Imprimir MINSA', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);
    app(OdontogramService::class)->openInitial($patient, Dentition::Adult);

    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);
    $this->actingAs($assistant);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->assertDontSee('data-testid="imprimir-minsa"', false);
});

test('la UI expone el enlace Imprimir MINSA', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);
    app(OdontogramService::class)->openInitial($patient, Dentition::Adult);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->assertSee('data-testid="imprimir-minsa"', false)
        ->assertSee('pdf-minsa', false);
});

test('no permite PDF de odontograma de otro paciente', function () {
    $patientA = Patient::factory()->create(['birth_date' => '1990-01-01']);
    $patientB = Patient::factory()->create(['birth_date' => '1985-05-05']);
    $chartB = app(OdontogramService::class)->openInitial($patientB, Dentition::Adult);

    $this->get(route('patients.odontogram.minsa-pdf', [
        'patient' => $patientA,
        'odontogram' => $chartB,
    ]))->assertNotFound();
});

test('sin permiso clínico no puede descargar el PDF', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);
    $chart = app(OdontogramService::class)->openInitial($patient, Dentition::Adult);

    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);

    $this->actingAs($assistant)
        ->get(route('patients.odontogram.minsa-pdf', [
            'patient' => $patient,
            'odontogram' => $chart,
        ]))
        ->assertForbidden();
});

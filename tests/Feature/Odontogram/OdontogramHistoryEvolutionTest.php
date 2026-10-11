<?php

use App\Enums\ClinicalNoteKind;
use App\Enums\Dentition;
use App\Enums\UserRole;
use App\Models\Patient;
use App\Models\User;
use App\Services\ClinicalNoteService;
use App\Services\OdontogramService;
use App\Services\TreatmentPlanService;
use Database\Seeders\CatalogoMinsaSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\ServiceCatalogSeeder;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CatalogoMinsaSeeder::class);

    $dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->actingAs($dentist);
});

test('el historial lista versiones y compara inicial con la vigente', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);
    $charts = app(OdontogramService::class);

    $charts->openInitial($patient, Dentition::Adult);
    $charts->recordFinding($patient->activeOdontogram(), [
        'finding_code' => 'fractura',
        'tooth' => 11,
    ]);
    $charts->evolve($patient->activeOdontogram());

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->call('setTab', 'historial')
        ->assertSee('data-testid="odo-historial-comparacion"', false)
        ->assertSee('data-testid="odo-historial-comparacion-visual"', false)
        ->assertSee('data-testid="odo-historial-leyenda"', false)
        ->assertSee('Azul: bueno o realizado', false)
        ->assertSee('data-testid="odo-compare-canvas"', false)
        ->assertSee('data-testid="odo-historial-timeline"', false)
        ->assertSee('Evolución 1 ·', false)
        ->call('openVersionFromHistory', (string) $patient->odontograms()->where('version', 1)->value('id'))
        ->assertSet('tab', 'odontograma')
        ->assertSee('Versión anterior: solo lectura');
});

test('la pestaña evolución enlaza a historia clínica y lista notas de evolución', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);

    app(ClinicalNoteService::class)->write($patient, ClinicalNoteKind::Evolution, 'Control de caries en pieza 16.');

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->call('openInitial')
        ->call('setTab', 'evolucion')
        ->assertSee('data-testid="odo-evolucion-notas"', false)
        ->assertSee('Control de caries')
        ->assertSee('Historia clínica', false);
});

test('la pestaña presupuesto enlaza al plan formal del paciente', function () {
    $this->seed(ServiceCatalogSeeder::class);

    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);
    $dentist = auth()->user();

    app(TreatmentPlanService::class)->create($patient, 'Plan desde odontograma', $dentist);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->call('openInitial')
        ->call('setTab', 'presupuesto')
        ->assertSee('data-testid="presupuesto-plan-formal"', false)
        ->assertSee('Abrir plan y presupuesto', false)
        ->assertSee('tab=plan', false);
});

test('el resumen enlaza al plan formal si existe', function () {
    $this->seed(ServiceCatalogSeeder::class);

    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);
    $dentist = auth()->user();

    app(TreatmentPlanService::class)->create($patient, 'Plan resumen', $dentist);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->call('openInitial')
        ->assertSee('data-testid="resumen-plan-formal"', false)
        ->assertSee('Abrir plan y presupuesto', false);
});

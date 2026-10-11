<?php

use App\Enums\Dentition;
use App\Enums\UserRole;
use App\Models\Patient;
use App\Models\User;
use App\Services\OdontogramService;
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

test('la cabecera muestra nombre, edad, HC, DNI y alertas clínicas', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01', 'document_number' => '45678912']);
    $patient->medicalHistory()->create([
        'has_allergies' => true,
        'allergies' => 'Penicilina',
        'takes_anticoagulants' => true,
    ]);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->assertSee($patient->full_name, false)
        ->assertSee('HC '.$patient->clinical_record_number)
        ->assertSee('DNI 45678912')
        ->assertSee('años')
        ->assertSee('Alergias: Penicilina')
        ->assertSee('Anticoagulantes');
});

test('el odontograma es la pestaña por defecto y las demás muestran su sección', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->call('openInitial')
        ->assertSet('tab', 'odontograma')
        ->assertSee('aria-label="Odontograma"', false)
        ->call('setTab', 'historial')
        ->assertSet('tab', 'historial')
        ->assertSee('La línea de tiempo de las versiones')
        ->assertSee('data-testid="odo-historial-timeline"', false)
        ->assertDontSee('aria-label="Odontograma"', false)
        ->call('setTab', 'inexistente')
        ->assertSet('tab', 'historial');
});

test('el selector de versión muestra la inicial y cada evolución con fecha', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->call('openInitial')
        ->call('evolve')
        ->assertSee('Inicial · ')
        ->assertSee('Evolución 1 · ');
});

test('una versión anterior es de solo lectura y no admite cambios ni notas', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);

    $component = Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->call('openInitial')
        ->call('pickFace', 16, 'O')
        ->call('pickFinding', 'lesion_caries')
        ->set('abbreviation', 'CE')
        ->call('applyMarking')
        ->assertHasNoErrors()
        ->call('evolve');

    $initial = $patient->odontograms()->where('version', 1)->firstOrFail();

    $component
        ->call('setVersion', (string) $initial->id)
        ->assertSee('Versión anterior: solo lectura')
        ->call('pickTooth', 17)
        ->assertSet('tooth', null)
        ->set('observations', 'No debe guardarse')
        ->call('pickFace', 11, 'V')
        ->assertSet('tooth', null);

    expect($initial->fresh()->observations)->toBeNull()
        ->and($initial->fresh()->findings()->count())->toBe(1)
        ->and($patient->activeOdontogram()?->findings()->count())->toBe(0);
});

test('las especificaciones y observaciones se autoguardan en el odontograma vigente', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->call('openInitial')
        ->set('specifications', 'Corona de porcelana en 16')
        ->assertHasNoErrors()
        ->set('observations', 'Paciente ansioso')
        ->assertSee('Guardado');

    $chart = $patient->activeOdontogram();

    expect($chart?->specifications)->toBe('Corona de porcelana en 16')
        ->and($chart?->observations)->toBe('Paciente ansioso');
});

test('las notas que exceden 2000 caracteres no se guardan', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->call('openInitial')
        ->set('observations', str_repeat('a', 2001))
        ->assertHasErrors(['notes']);

    expect($patient->activeOdontogram()?->observations)->toBeNull();
});

test('en tablet el panel inferior se expande al elegir una pieza', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->call('openInitial')
        ->assertSee('data-testid="odo-mobile-sheet"', false)
        ->assertSet('mobileSheetExpanded', false)
        ->call('pickTooth', 16)
        ->assertSet('mobileSheetExpanded', true)
        ->assertSee('Pieza 16 · Registro', false)
        ->assertSee('id="odo-panel-body"', false)
        ->call('closeTooth')
        ->assertSet('mobileSheetExpanded', false);
});

test('el gráfico expone contenedor con desplazamiento horizontal', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->call('openInitial')
        ->assertSee('data-testid="odo-scroll"', false);
});

test('el resumen cuenta caries, ausentes y pendientes en rojo, agrupados por pieza', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);
    $service = app(OdontogramService::class);
    $chart = $service->openInitial($patient, Dentition::Adult);

    $service->recordFinding($chart, ['finding_code' => 'lesion_caries', 'tooth' => 16, 'surfaces' => ['O'], 'abbreviation' => 'CE']);
    $service->recordFinding($chart, ['finding_code' => 'pieza_ausente', 'tooth' => 17, 'abbreviation' => 'DNE']);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->assertSee('Resumen de la boca')
        ->assertSee('data-testid="resumen-caries">1</dd>', false)
        ->assertSee('data-testid="resumen-ausentes">1</dd>', false)
        ->assertSee('data-testid="resumen-restauraciones">0</dd>', false)
        ->assertSee('data-testid="resumen-rojos">1</dd>', false)
        ->assertSee('Pieza 16')
        ->assertSee('Pieza 17');
});

test('anular un hallazgo desde el resumen exige motivo', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);
    $service = app(OdontogramService::class);
    $chart = $service->openInitial($patient, Dentition::Adult);
    $finding = $service->recordFinding($chart, ['finding_code' => 'lesion_caries', 'tooth' => 16, 'surfaces' => ['O'], 'abbreviation' => 'CE']);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->call('openVoid', $finding->id)
        ->set('voidReason', 'Error de carga')
        ->call('confirmVoid')
        ->assertSet('voidFindingId', null);

    expect($finding->fresh()->voided_at)->not->toBeNull();
});

test('la pestaña Presupuesto lista hallazgos en rojo con total referencial', function () {
    $this->seed(ServiceCatalogSeeder::class);

    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->call('openInitial')
        ->call('pickTooth', 16)
        ->call('pickFinding', 'fractura')
        ->call('setTab', 'presupuesto')
        ->assertSet('tab', 'presupuesto')
        ->assertSee('Presupuesto sugerido', false)
        ->assertSee('data-testid="presupuesto-lineas"', false)
        ->assertSee('data-testid="presupuesto-total"', false)
        ->assertSee('S/ 160.00', false);
});

<?php

use App\Enums\PeriodontogramStatus;
use App\Enums\UserRole;
use App\Models\Clinic;
use App\Models\Patient;
use App\Models\PeriodontogramSite;
use App\Models\PeriodontogramSnapshot;
use App\Models\PeriodontogramTooth;
use App\Models\User;
use App\Services\PeriodontogramService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->actingAs($this->dentist);

    $this->patient = Patient::factory()->create(['birth_date' => '1990-01-01']);
});

test('la ficha muestra la pestaña Periodontograma al odontólogo', function () {
    $this->get(route('patients.show', [$this->patient, 'tab' => 'periodontograma']))
        ->assertOk()
        ->assertSee('Periodontograma')
        ->assertSee('Sin exámenes periodontales')
        ->assertSee('Nuevo examen');
});

test('recepción ve la pestaña sin datos del periodontograma', function () {
    $reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);
    $this->actingAs($reception);

    $this->get(route('patients.show', [$this->patient, 'tab' => 'periodontograma']))
        ->assertOk()
        ->assertSee('No tienes permiso para ver el periodontograma.')
        ->assertDontSee('Nuevo examen');
});

test('el odontólogo registra un examen completo desde el panel', function () {
    $component = Volt::test('patients.periodontogram-panel', ['patientId' => $this->patient->id])
        ->assertSee('Sin exámenes periodontales')
        ->call('openDraft')
        ->assertHasNoErrors()
        ->assertSee('Examen periodontal abierto en borrador.')
        ->assertSee('Cerrar examen')
        ->assertSee('Arcada superior')
        ->assertSee('Arcada inferior');

    $snapshot = PeriodontogramSnapshot::query()->where('patient_id', $this->patient->id)->firstOrFail();
    expect($component->get('snapshotId'))->toBe($snapshot->id);

    $component
        ->call('saveSite', 16, 'MV', 'probing_depth_mm', '5')
        ->call('saveSite', 16, 'MV', 'gingival_margin_mm', '1')
        ->call('toggleSite', 16, 'MV', 'bleeding')
        ->call('saveTooth', 16, 'mobility', '1')
        ->call('saveTooth', 16, 'furcation_buccal', 'II')
        ->call('saveToothState', 18, 'absent')
        ->assertHasNoErrors();

    $site = PeriodontogramSite::query()->where('snapshot_id', $snapshot->id)->where('tooth_number', 16)->where('site_code', 'MV')->firstOrFail();
    expect($site->probing_depth_mm)->toBe(5)
        ->and($site->gingival_margin_mm)->toBe(1)
        ->and($site->cal())->toBe(6)
        ->and($site->bleeding)->toBeTrue();

    $tooth16 = PeriodontogramTooth::query()->where('snapshot_id', $snapshot->id)->where('tooth_number', 16)->firstOrFail();
    $tooth18 = PeriodontogramTooth::query()->where('snapshot_id', $snapshot->id)->where('tooth_number', 18)->firstOrFail();
    expect($tooth16->mobility)->toBe(1)
        ->and($tooth16->furcation_buccal)->toBe('II')
        ->and($tooth18->is_present)->toBeFalse();

    $component
        ->set('notes', 'Periodontitis localizada; control en 3 meses.')
        ->call('closeSnapshot')
        ->assertHasNoErrors()
        ->assertSee('Examen cerrado. Los índices quedaron registrados.')
        ->assertDontSee('Cerrar examen')
        ->assertSee('Nuevo examen');

    $snapshot->refresh();
    expect($snapshot->status)->toBe(PeriodontogramStatus::Closed)
        ->and($snapshot->notes)->toBe('Periodontitis localizada; control en 3 meses.')
        ->and($snapshot->indices['sites_4mm'])->toBe(1)
        ->and($snapshot->indices['present_teeth'])->toBe(31);
});

test('los errores de validación se muestran en el panel', function () {
    Volt::test('patients.periodontogram-panel', ['patientId' => $this->patient->id])
        ->call('openDraft')
        ->call('saveSite', 16, 'MV', 'probing_depth_mm', '20')
        ->assertHasErrors('form')
        ->assertSee('La profundidad de sondaje va de 0 a 15 mm.')
        ->call('saveSite', 16, 'MV', 'bleeding', '1')
        ->assertHasErrors('form')
        ->call('saveToothState', 16, 'roto')
        ->assertHasErrors('form');

    expect(PeriodontogramSite::query()->count())->toBe(0);
});

test('cerrar sin sondaje muestra el error y deja el borrador', function () {
    Volt::test('patients.periodontogram-panel', ['patientId' => $this->patient->id])
        ->call('openDraft')
        ->call('closeSnapshot')
        ->assertHasErrors('form')
        ->assertSee('Registra al menos una profundidad de sondaje antes de cerrar el examen.');

    expect(PeriodontogramSnapshot::query()->value('status'))->toBe(PeriodontogramStatus::Draft);
});

test('descartar el borrador vuelve al estado vacío', function () {
    Volt::test('patients.periodontogram-panel', ['patientId' => $this->patient->id])
        ->call('openDraft')
        ->call('discardDraft')
        ->assertHasNoErrors()
        ->assertSee('Borrador descartado.')
        ->assertSet('snapshotId', null)
        ->assertSee('Sin exámenes periodontales');

    expect(PeriodontogramSnapshot::query()->count())->toBe(0);
});

test('compara el examen actual con uno anterior', function () {
    $service = app(PeriodontogramService::class);
    $first = $service->openDraft($this->patient);
    $service->updateSite($first, 26, 'V', ['probing_depth_mm' => 3]);
    $first = $service->close($first);

    $second = $service->openDraft($this->patient);
    $service->updateSite($second, 26, 'V', ['probing_depth_mm' => 6]);

    Volt::test('patients.periodontogram-panel', ['patientId' => $this->patient->id])
        ->assertSet('snapshotId', $second->id)
        ->set('compareId', (string) $first->id)
        ->assertSee('Sitios que empeoraron (1)')
        ->assertSee('Sitios que mejoraron (0)')
        ->set('compareId', (string) $second->id)
        ->assertSet('compareId', '');
});

test('el asistente ve el examen pero no puede registrar', function () {
    $service = app(PeriodontogramService::class);
    $snapshot = $service->openDraft($this->patient);
    $service->updateSite($snapshot, 16, 'MV', ['probing_depth_mm' => 4]);

    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);
    $this->actingAs($assistant);

    Volt::test('patients.periodontogram-panel', ['patientId' => $this->patient->id])
        ->assertSee('Arcada superior')
        ->assertDontSee('Nuevo examen')
        ->assertDontSee('Cerrar examen')
        ->assertDontSee('Descargar PDF')
        ->call('saveSite', 16, 'MV', 'probing_depth_mm', '6')
        ->assertForbidden();

    expect(PeriodontogramSite::query()->where('snapshot_id', $snapshot->id)->value('probing_depth_mm'))->toBe(4);
});

test('el panel no carga pacientes de otra clínica', function () {
    $other = Clinic::query()->create(['trade_name' => 'Remota']);
    $foreign = Patient::factory()->create(['clinic_id' => $other->id]);

    expect(fn () => Volt::test('patients.periodontogram-panel', ['patientId' => $foreign->id]))
        ->toThrow(ModelNotFoundException::class);
});

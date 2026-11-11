<?php

use App\Enums\ClinicalNoteKind;
use App\Enums\Dentition;
use App\Enums\UserRole;
use App\Models\OdontogramFinding;
use App\Models\Patient;
use App\Models\User;
use App\Services\ClinicalNoteService;
use App\Services\OdontogramService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->patient = Patient::factory()->create(['birth_date' => '1990-01-01']);
    $this->dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);
    $this->reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);

    $this->actingAs($this->dentist);
    $this->chart = app(OdontogramService::class)->openInitial($this->patient, Dentition::Adult);
});

test('el asistente ve el odontograma en solo lectura', function () {
    $this->actingAs($this->assistant);

    $this->get(route('patients.odontogram', $this->patient))->assertOk();

    expect($this->assistant->can('odontogram.view'))->toBeTrue()
        ->and($this->assistant->can('odontogram.edit'))->toBeFalse()
        ->and($this->assistant->can('clinical.view'))->toBeFalse();
});

test('el servidor rechaza que el asistente registre un hallazgo', function () {
    $this->actingAs($this->assistant);

    expect(fn () => app(OdontogramService::class)->recordFinding($this->chart, [
        'finding_code' => 'lesion_caries',
        'tooth' => 16,
        'surfaces' => ['O'],
        'abbreviation' => 'CE',
    ]))->toThrow(AuthorizationException::class);
});

test('el asistente no puede guardar desde la pantalla del odontograma', function () {
    $this->actingAs($this->assistant);

    $before = OdontogramFinding::query()->count();

    Volt::test('pages.patients.odontogram', ['patient' => $this->patient])
        ->call('applyMarking');

    expect(OdontogramFinding::query()->count())->toBe($before);
});

test('el asistente no lee las notas de evolución desde el odontograma', function () {
    app(ClinicalNoteService::class)->write($this->patient, ClinicalNoteKind::Evolution, 'Nota clínica reservada.');

    $this->actingAs($this->assistant);

    Volt::test('pages.patients.odontogram', ['patient' => $this->patient])
        ->call('setTab', 'evolucion')
        ->assertSee('data-testid="odo-evolucion-sin-permiso"', false)
        ->assertDontSee('Nota clínica reservada')
        ->assertDontSee('data-testid="odo-evolucion-notas"', false);
});

test('recepción sigue sin acceso al odontograma', function () {
    $this->actingAs($this->reception);

    $this->get(route('patients.odontogram', $this->patient))->assertForbidden();
});

<?php

use App\Enums\UserRole;
use App\Models\MinsaFinding;
use App\Models\OdontogramFinding;
use App\Models\Patient;
use App\Models\User;
use App\Support\MinsaCatalog;
use App\Support\OdontogramSpecialties;
use Database\Seeders\CatalogoMinsaSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CatalogoMinsaSeeder::class);

    $dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->actingAs($dentist);
});

test('cada hallazgo del catálogo queda en una sola especialidad', function () {
    $grouped = collect(OdontogramSpecialties::tabs())
        ->keys()
        ->reject(fn (string $key) => $key === 'todos')
        ->flatMap(fn (string $key) => OdontogramSpecialties::codes($key));

    expect($grouped->duplicates()->all())->toBe([])
        ->and($grouped->sort()->values()->all())
        ->toEqual(MinsaFinding::query()->pluck('code')->sort()->values()->all());
});

test('el selector filtra por especialidad y por búsqueda', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->call('openInitial')
        ->call('setSpecialty', 'ortodoncia')
        ->assertSet('specialty', 'ortodoncia')
        ->assertSee('data-testid="odo-catalog-alpine"', false);

    expect(MinsaCatalog::filter('ortodoncia', '')->pluck('code')->contains('diastema'))->toBeTrue()
        ->and(MinsaCatalog::filter('ortodoncia', '')->pluck('code')->contains('lesion_caries'))->toBeFalse()
        ->and(MinsaCatalog::filter('todos', 'fractura')->pluck('code')->all())->toBe(['fractura']);
});

test('las tarjetas muestran su detalle en un popover accesible', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->call('openInitial')
        ->assertSee('data-testid="odo-catalog-alpine"', false)
        ->assertSee('role="tooltip"', false)
        ->assertSee('id="odo-catalog-search"', false);
});

test('Recientes guarda los últimos hallazgos elegidos sin repetirlos', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->call('openInitial')
        ->call('pickFinding', 'fractura')
        ->call('pickFinding', 'diastema')
        ->call('pickFinding', 'fractura')
        ->assertSee('Recientes');

    expect(session('odontograma.recientes'))->toBe(['fractura', 'diastema']);
});

test('dos clics guardan un hallazgo completo: hallazgo y pieza', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->call('openInitial')
        ->call('pickFinding', 'fractura')
        ->call('pickTooth', 16)
        ->assertSet('findingCode', null);

    expect(OdontogramFinding::query()->where('finding_code', 'fractura')->count())->toBe(1);
});

test('con varias siglas no guarda hasta elegir una', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->call('openInitial')
        ->call('pickFinding', 'defectos_desarrollo_esmalte')
        ->call('pickTooth', 16)
        ->assertSet('abbreviation', null);

    expect(OdontogramFinding::query()->where('finding_code', 'defectos_desarrollo_esmalte')->count())->toBe(0);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->call('pickFinding', 'defectos_desarrollo_esmalte')
        ->call('pickTooth', 17)
        ->call('setAbbreviation', 'PE');

    expect(OdontogramFinding::query()->where('finding_code', 'defectos_desarrollo_esmalte')->count())->toBe(1);
});

test('el pincel registra el hallazgo en cada pieza tocada sin volver a elegirlo', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->call('openInitial')
        ->call('toggleBrush')
        ->assertSet('brush', true)
        ->call('pickFinding', 'fractura')
        ->call('pickTooth', 16)
        ->call('pickTooth', 17)
        ->assertSet('findingCode', 'fractura')
        ->assertSet('brush', true);

    expect(OdontogramFinding::query()->where('finding_code', 'fractura')->count())->toBe(2);
});

test('el pincel no aplica a hallazgos de cara y solo selecciona la pieza', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->call('openInitial')
        ->call('toggleBrush')
        ->call('pickFinding', 'lesion_caries')
        ->call('pickTooth', 16)
        ->assertSet('tooth', 16);

    expect(OdontogramFinding::query()->where('finding_code', 'lesion_caries')->count())->toBe(0);
});

test('Esc cancela el pincel y el hallazgo elegido', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->call('openInitial')
        ->call('toggleBrush')
        ->call('pickFinding', 'fractura')
        ->call('cancelMarking')
        ->assertSet('brush', false)
        ->assertSet('findingCode', null);
});

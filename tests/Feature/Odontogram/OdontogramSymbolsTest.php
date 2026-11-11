<?php

use App\Enums\UserRole;
use App\Models\Patient;
use App\Models\User;
use Database\Seeders\CatalogoMinsaSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CatalogoMinsaSeeder::class);

    $dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->actingAs($dentist);
});

test('la fusión se guarda entre dos piezas y se dibuja con dos óvalos', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->call('openInitial')
        ->call('pickTooth', 11)
        ->call('pickFinding', 'fusion')
        ->call('pickTooth', 12)
        ->call('confirmMultiMarking')
        ->assertHasNoErrors()
        ->assertSee('rx="26"', false);

    $finding = $patient->activeOdontogram()?->findings()->first();

    expect($finding?->origin->value)->toBe('between')
        ->and($finding?->tooth_to)->toBe(12)
        ->and($finding?->condition->value)->toBe('good');
});

test('el sellante se dibuja como fisura en la oclusal y pide su sigla S', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->call('openInitial')
        ->call('pickFace', 16, 'o')
        ->call('pickFinding', 'sellantes')
        ->call('setCondition', 'good')
        ->set('abbreviation', 'S')
        ->call('applyMarking')
        ->assertHasNoErrors()
        ->assertSee('data-style="fissure"', false);
});

test('la giroversión exige sentido H o A y dibuja la flecha según la elección', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->call('openInitial')
        ->call('pickTooth', 11)
        ->call('pickFinding', 'giroversion')
        ->call('applyMarking')
        ->assertSet('findingCode', 'giroversion');

    expect($patient->activeOdontogram()?->findings()->count())->toBe(0);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->call('openInitial')
        ->call('pickTooth', 11)
        ->call('pickFinding', 'giroversion')
        ->assertSee('Sentido del giro', false)
        ->set('abbreviation', 'A')
        ->call('applyMarking')
        ->assertHasNoErrors();

    expect($patient->activeOdontogram()?->findings()->first()?->abbreviation)->toBe('A');
});

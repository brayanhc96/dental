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
});

test('el odontograma abre el inicial y registra caries en la pieza 16', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);
    $dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->actingAs($dentist);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->assertSee('Sin odontograma vigente', false)
        ->call('openInitial')
        ->assertSet('chart.version', 1)
        ->call('pickFinding', 'lesion_caries')
        ->call('pickTooth', 16)
        ->set('surfaces', ['O'])
        ->set('abbreviation', 'CE')
        ->call('applyMarking')
        ->assertHasNoErrors()
        ->assertSee('Lesión de caries dental', false);

    expect($patient->activeOdontogram()?->findings()->count())->toBe(1);
});

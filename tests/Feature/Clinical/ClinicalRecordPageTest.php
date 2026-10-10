<?php

use App\Enums\UserRole;
use App\Models\Patient;
use App\Models\User;
use Database\Seeders\Cie10Seeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(Cie10Seeder::class);
});

test('la historia clínica pide permiso clinical.view', function () {
    $patient = Patient::factory()->create();
    $this->actingAs(User::factory()->create()->assignRole(UserRole::Receptionist->value))
        ->get(route('patients.clinical', $patient))
        ->assertForbidden();
});

test('el odontólogo escribe y firma una nota desde la UI', function () {
    $patient = Patient::factory()->create();
    $dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);

    $this->actingAs($dentist);

    Volt::test('pages.patients.clinical', ['patient' => $patient])
        ->assertOk()
        ->set('body', 'Control sin molestias')
        ->call('saveNote')
        ->assertHasNoErrors()
        ->assertSee('Control sin molestias');

    $noteId = (int) $patient->clinicalNotes()->value('id');

    Volt::test('pages.patients.clinical', ['patient' => $patient])
        ->call('signNote', $noteId)
        ->assertHasNoErrors();

    expect($patient->clinicalNotes()->first()?->signed_at)->not->toBeNull();
});

<?php

use App\Enums\UserRole;
use App\Models\Patient;
use App\Models\User;
use Database\Seeders\Permissions\PdfPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(PdfPermissionsSeeder::class);
    $this->patient = Patient::factory()->create();
});

test('el odontólogo descarga la receta y el consentimiento en PDF', function () {
    $this->actingAs(User::factory()->create()->assignRole(UserRole::Dentist->value));

    $this->get(route('patients.prescription.pdf', $this->patient))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    $this->get(route('patients.consent.pdf', $this->patient))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
});

test('el asistente y la recepción no descargan la receta ni el consentimiento', function (UserRole $role) {
    $this->actingAs(User::factory()->create()->assignRole($role->value));

    $this->get(route('patients.prescription.pdf', $this->patient))->assertForbidden();
    $this->get(route('patients.consent.pdf', $this->patient))->assertForbidden();
})->with([UserRole::Assistant, UserRole::Receptionist]);

test('invitado no descarga PDF', function () {
    $this->get(route('patients.prescription.pdf', $this->patient))->assertRedirect();
});

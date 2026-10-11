<?php

use App\Enums\UserRole;
use App\Models\MedicalHistory;
use App\Models\Patient;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->patient = Patient::factory()->create();
    MedicalHistory::query()->create([
        'clinic_id' => 1,
        'patient_id' => $this->patient->id,
        'has_allergies' => true,
        'allergies' => 'Penicilina',
        'takes_anticoagulants' => true,
        'is_pregnant' => true,
        'conditions' => ['diabetes', 'hypertension', 'other'],
        'conditions_other' => 'Texto clínico confidencial',
    ]);
});

test('recepción ve el banner de riesgo sin detalle clínico ni enlace a HC', function () {
    $this->actingAs(User::factory()->create()->assignRole(UserRole::Receptionist->value));

    $this->get(route('patients.show', $this->patient))
        ->assertOk()
        ->assertSee('Alergia: Penicilina')
        ->assertSee('Anticoagulantes')
        ->assertSee('Embarazo')
        ->assertSee('Diabetes')
        ->assertSee('Hipertensión')
        ->assertDontSee('Texto clínico confidencial')
        ->assertDontSee(route('patients.clinical', $this->patient), false)
        ->assertDontSee(route('patients.odontogram', $this->patient), false);

    $this->get(route('patients.clinical', $this->patient))->assertForbidden();
    $this->get(route('patients.odontogram', $this->patient))->assertForbidden();
});

test('el asistente ve el mismo banner y no la historia clínica', function () {
    $this->actingAs(User::factory()->create()->assignRole(UserRole::Assistant->value));

    $this->get(route('patients.show', $this->patient))
        ->assertOk()
        ->assertSee('Alergia: Penicilina')
        ->assertDontSee('Texto clínico confidencial');

    $this->get(route('patients.clinical', $this->patient))->assertForbidden();
});

test('el banner de recepción no incluye condiciones de texto libre', function () {
    $banner = $this->patient->alertBanner();

    expect($banner)->toContain('Alergia: Penicilina', 'Anticoagulantes', 'Embarazo', 'Diabetes', 'Hipertensión')
        ->and(implode(' ', $banner))->not->toContain('Texto clínico confidencial');
});

test('el odontólogo y el admin sí ven la historia clínica y el detalle completo', function () {
    $this->actingAs(User::factory()->create()->assignRole(UserRole::Dentist->value));

    $this->get(route('patients.show', $this->patient))
        ->assertOk()
        ->assertSee('Texto clínico confidencial');

    $this->get(route('patients.clinical', $this->patient))->assertOk();

    $this->actingAs(User::query()->where('email', 'admin@consultorio.test')->first()
        ?? User::factory()->create()->assignRole(UserRole::Admin->value));

    $this->get(route('patients.clinical', $this->patient))->assertOk();
});

test('los permisos quedan: clinical.view solo odontólogo y admin', function () {
    $reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);
    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);
    $dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);

    expect($reception->can('clinical.view'))->toBeFalse()
        ->and($assistant->can('clinical.view'))->toBeFalse()
        ->and($dentist->can('clinical.view'))->toBeTrue()
        ->and($reception->can('clinical.alerts.view'))->toBeTrue()
        ->and($assistant->can('clinical.alerts.view'))->toBeTrue();
});

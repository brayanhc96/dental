<?php

use App\Enums\UserRole;
use App\Models\Patient;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('el directorio encuentra por apellido sin tilde y por celular', function () {
    $admin = User::query()->where('email', 'admin@consultorio.test')->first();
    $this->actingAs($admin);

    Patient::factory()->create([
        'first_names' => 'Lucía',
        'paternal_surname' => 'Pérez',
        'phone_e164' => '+51987654321',
        'clinical_record_number' => 'HC-000010',
        'document_number' => '44556677',
    ]);

    $this->get(route('patients.index'))->assertOk()->assertSee('Pérez');

    Volt::test('pages.patients.index')
        ->set('search', 'perez')
        ->assertSee('Pérez');

    Volt::test('pages.patients.index')
        ->set('search', '987654321')
        ->assertSee('Pérez');
});

test('alta valida crea HC y ficha', function () {
    $reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);
    $this->actingAs($reception);

    Volt::test('pages.patients.form')
        ->set('document_number', '12345678')
        ->set('first_names', 'Ana')
        ->set('paternal_surname', 'Quispe')
        ->set('birth_date', '1990-04-04')
        ->set('phone_e164', '987654321')
        ->set('data_consent', true)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect();

    $patient = Patient::query()->where('document_number', '12345678')->first();

    expect($patient)->not->toBeNull()
        ->and($patient->clinical_record_number)->toBe('HC-000001')
        ->and($patient->phone_e164)->toBe('+51987654321')
        ->and($patient->medicalHistory)->not->toBeNull();

    $this->get(route('patients.show', $patient))->assertOk()->assertSee('Quispe')->assertSee('HC-000001');
});

test('dni corto y menor sin apoderado fallan en el formulario', function () {
    $reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);
    $this->actingAs($reception);

    Volt::test('pages.patients.form')
        ->set('document_number', '1234567')
        ->set('first_names', 'Ana')
        ->set('paternal_surname', 'Quispe')
        ->set('birth_date', '1990-04-04')
        ->set('data_consent', true)
        ->call('save')
        ->assertHasErrors(['document_number' => 'El DNI debe tener exactamente 8 dígitos.']);

    Volt::test('pages.patients.form')
        ->set('document_number', '22334455')
        ->set('first_names', 'Nino')
        ->set('paternal_surname', 'Rojas')
        ->set('birth_date', now()->subYears(8)->toDateString())
        ->set('data_consent', true)
        ->call('save')
        ->assertHasErrors(['guardian_name']);
});

test('el asistente ve el directorio y no el alta', function () {
    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);
    $patient = Patient::factory()->create(['paternal_surname' => 'Soto']);

    $this->actingAs($assistant);

    $this->get(route('patients.index'))->assertOk()->assertSee('Soto');
    $this->get(route('patients.create'))->assertForbidden();

    $reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);
    $this->actingAs($reception);
    $this->get(route('patients.show', $patient))->assertOk()->assertSee('No tienes permiso para ver la anamnesis');
});

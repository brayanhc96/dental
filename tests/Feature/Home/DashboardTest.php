<?php

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\User;
use Database\Seeders\Permissions\CashPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CashPermissionsSeeder::class);

    $this->dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->otherDentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);
});

function todayAppointment(object $test, User $dentist, string $name, AppointmentStatus $status = AppointmentStatus::Scheduled): Appointment
{
    $patient = Patient::factory()->create(['first_names' => $name, 'paternal_surname' => 'Pruebas', 'maternal_surname' => 'Lopez']);

    $appointment = (new Appointment)->forceFill([
        'clinic_id' => 1,
        'public_code' => strtoupper(substr(md5(uniqid('', true)), 0, 8)),
        'patient_id' => $patient->id,
        'dentist_id' => $dentist->id,
        'starts_at' => now()->addMinutes(5),
        'ends_at' => now()->addMinutes(50),
        'status' => $status,
        'source' => AppointmentSource::Staff,
    ]);
    $appointment->save();

    return $appointment;
}

test('el inicio muestra las citas de hoy que el usuario puede ver', function () {
    todayAppointment($this, $this->dentist, 'Ana');

    $this->actingAs($this->dentist)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Citas de hoy')
        ->assertSee('Pruebas Lopez, Ana');
});

test('el odontólogo no ve citas de otro odontólogo', function () {
    todayAppointment($this, $this->otherDentist, 'Beatriz');

    $this->actingAs($this->dentist)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('Pruebas Lopez, Beatriz')
        ->assertSee('No hay citas hoy');
});

test('el saldo pendiente solo aparece con permiso de cobros', function () {
    $this->actingAs($this->reception)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Saldo pendiente');

    $this->actingAs($this->dentist)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('Saldo pendiente');
});

test('registrar atención en el inicio solo con cita en atención y permiso clínico', function () {
    $inChair = todayAppointment($this, $this->dentist, 'Carla', AppointmentStatus::InChair);

    $this->actingAs($this->dentist)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee(route('appointments.attend', $inChair), false);

    $this->actingAs($this->reception)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee(route('appointments.attend', $inChair), false);
});

test('sin citas hoy el inicio muestra el estado vacío', function () {
    $this->actingAs($this->reception)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('No hay citas hoy')
        ->assertSee('No hay próximas citas.');
});

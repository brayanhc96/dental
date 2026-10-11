<?php

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->patient = Patient::factory()->create();
    $this->dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);
});

function appointmentWithStatus(object $test, AppointmentStatus $status): Appointment
{
    $appointment = (new Appointment)->forceFill([
        'clinic_id' => 1,
        'public_code' => strtoupper(substr(md5(uniqid('', true)), 0, 8)),
        'patient_id' => $test->patient->id,
        'dentist_id' => $test->dentist->id,
        'starts_at' => now()->subHour(),
        'ends_at' => now()->subMinutes(15),
        'status' => $status,
        'source' => AppointmentSource::Staff,
    ]);
    $appointment->save();

    return $appointment;
}

test('la ficha muestra Registrar atención con cita en atención para el odontólogo', function () {
    $appointment = appointmentWithStatus($this, AppointmentStatus::InChair);
    $this->actingAs($this->dentist);

    $this->get(route('patients.show', $this->patient))
        ->assertOk()
        ->assertSee(route('appointments.attend', $appointment), false)
        ->assertSee('Registrar atención');
});

test('sin cita en atención la ficha avisa y no muestra el botón', function () {
    appointmentWithStatus($this, AppointmentStatus::Scheduled);
    $this->actingAs($this->dentist);

    $this->get(route('patients.show', $this->patient))
        ->assertOk()
        ->assertSee('No hay cita en atención en este momento.')
        ->assertDontSee('Registrar atención');
});

test('la recepción no ve el botón de atención en la ficha', function () {
    appointmentWithStatus($this, AppointmentStatus::InChair);
    $this->actingAs($this->reception);

    $this->get(route('patients.show', $this->patient))
        ->assertOk()
        ->assertDontSee('Registrar atención');
});

test('el diálogo de la agenda muestra Registrar atención solo al odontólogo con cita en atención', function () {
    $inChair = appointmentWithStatus($this, AppointmentStatus::InChair);

    $this->actingAs($this->dentist);
    Volt::test('pages.appointments.index')
        ->call('openAppointment', $inChair->id)
        ->assertSee('Registrar atención');

    $this->actingAs($this->reception);
    Volt::test('pages.appointments.index')
        ->call('openAppointment', $inChair->id)
        ->assertDontSee('Registrar atención');

    $scheduled = appointmentWithStatus($this, AppointmentStatus::Scheduled);
    $this->actingAs($this->dentist);
    Volt::test('pages.appointments.index')
        ->call('openAppointment', $scheduled->id)
        ->assertDontSee('Registrar atención');
});

<?php

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\OnlineBookingRequest;
use App\Models\Patient;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->other = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);
});

/** Solicitud web (cita requested + registro de solicitud). */
function webRequest(object $test, User $dentist, string $code): Appointment
{
    $patient = Patient::factory()->create(['status' => 'prospect']);
    $appointment = (new Appointment)->forceFill([
        'clinic_id' => 1,
        'public_code' => strtoupper(substr(md5(uniqid('', true)), 0, 8)),
        'patient_id' => $patient->id,
        'dentist_id' => $dentist->id,
        'starts_at' => now()->addDays(3),
        'ends_at' => now()->addDays(3)->addMinutes(30),
        'status' => AppointmentStatus::Requested,
        'source' => AppointmentSource::Online,
    ]);
    $appointment->save();

    OnlineBookingRequest::query()->create([
        'clinic_id' => 1,
        'appointment_id' => $appointment->id,
        'patient_id' => $patient->id,
        'code' => $code,
        'manage_token_hash' => hash('sha256', 'x'),
        'status' => 'received',
    ]);

    return $appointment;
}

test('el odontólogo ve solo las solicitudes de su agenda', function () {
    $mine = webRequest($this, $this->dentist, 'MINE0001');
    $theirs = webRequest($this, $this->other, 'THEIRS01');

    $this->actingAs($this->dentist);

    Volt::test('pages.appointments.requests')
        ->assertSee($mine->patient->full_name)
        ->assertDontSee($theirs->patient->full_name);
});

test('la recepción ve todas las solicitudes y el badge del menú', function () {
    webRequest($this, $this->dentist, 'RECEP001');
    webRequest($this, $this->other, 'RECEP002');

    $this->actingAs($this->reception);

    Volt::test('pages.appointments.requests')->assertSee('Solicitudes web');
    $this->get(route('appointments.requests'))->assertOk()->assertSee('2 solicitudes pendientes');
});

test('confirmar una solicitud la pasa a confirmada', function () {
    $appointment = webRequest($this, $this->dentist, 'CONFIRM1');
    $this->actingAs($this->dentist);

    Volt::test('pages.appointments.requests')->call('confirm', $appointment->id)->assertHasNoErrors();

    expect($appointment->refresh()->status)->toBe(AppointmentStatus::Confirmed)
        ->and(OnlineBookingRequest::query()->where('code', 'CONFIRM1')->value('status'))->toBe('confirmed');
});

test('rechazar exige motivo y cancela la cita', function () {
    $appointment = webRequest($this, $this->dentist, 'REJECT01');
    $this->actingAs($this->dentist);

    Volt::test('pages.appointments.requests')
        ->set('reason', 'no')
        ->call('reject', $appointment->id)
        ->assertHasErrors(['reason']);

    expect($appointment->refresh()->status)->toBe(AppointmentStatus::Requested);

    Volt::test('pages.appointments.requests')
        ->set('reason', 'Sin cupo esa semana')
        ->call('reject', $appointment->id)
        ->assertHasNoErrors();

    expect($appointment->refresh()->status)->toBe(AppointmentStatus::Cancelled)
        ->and(OnlineBookingRequest::query()->where('code', 'REJECT01')->value('status'))->toBe('rejected');
});

test('la recepción no ve la bandeja sin permiso de agenda', function () {
    $guest = User::factory()->create();
    $this->actingAs($guest);

    $this->get(route('appointments.requests'))->assertForbidden();
});

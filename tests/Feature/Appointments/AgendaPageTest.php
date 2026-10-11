<?php

use App\Enums\AppointmentStatus;
use App\Enums\ScheduleExceptionType;
use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\MedicalHistory;
use App\Models\Patient;
use App\Models\ProfessionalSchedule;
use App\Models\Room;
use App\Models\ScheduleException;
use App\Models\User;
use App\Services\AppointmentBookingService;
use App\Support\ClinicClock;
use Carbon\Carbon;
use Database\Seeders\ClinicScheduleSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(ClinicScheduleSeeder::class);
    Carbon::setTestNow(Carbon::parse('2026-10-12 08:00:00', 'America/Lima'));
});

afterEach(function () {
    Carbon::setTestNow();
});

test('la agenda pide login a invitados', function () {
    $this->get(route('appointments.index'))->assertRedirect('/login');
});

test('sin permiso de agenda responde 403', function () {
    $this->actingAs(User::factory()->create())->get(route('appointments.index'))->assertForbidden();
});

test('recepción abre la agenda con el calendario', function () {
    $this->actingAs(agendaUser(UserRole::Receptionist))
        ->get(route('appointments.index'))
        ->assertOk()
        ->assertSee('agenda-calendar', false);
});

test('view_own solo ve su agenda en el feed y no puede abrir la ajena', function () {
    $this->actingAs(agendaAdmin());
    $ana = agendaDentist('Dra. Ana');
    $luis = agendaDentist('Dr. Luis');
    $mine = agendaBook(Patient::factory()->create(), $ana, '10:00', '11:00');
    $theirs = agendaBook(Patient::factory()->create(), $luis, '10:00', '11:00');

    $this->actingAs($ana);
    $component = Volt::test('pages.appointments.index')
        ->assertSet('filterDentist', (string) $ana->id)
        ->assertDontSee($luis->name)
        ->call('agendaFeed', ...agendaWeek())
        ->assertReturned(fn (array $feed) => collect($feed['events'])->pluck('id')->map(fn ($id) => (int) $id)->all() === [(int) $mine->id]);

    expect(fn () => $component->call('openAppointment', $theirs->id))->toThrow(ModelNotFoundException::class);
});

test('crear cita desde la agenda guarda la hora de Lima en UTC', function () {
    $this->actingAs(agendaAdmin());
    $ana = agendaDentist('Dra. Ana');
    $room = Room::query()->orderBy('sort_order')->firstOrFail();
    $patient = Patient::factory()->create();

    Volt::test('pages.appointments.index')
        ->call('openNew', '2026-10-12', '10:00')
        ->assertSet('dialogOpen', true)
        ->call('pickPatient', $patient->id)
        ->set('dentistId', (string) $ana->id)
        ->set('roomId', (string) $room->id)
        ->set('reason', 'Control')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('dialogOpen', false)
        ->assertDispatched('agenda-refresh');

    $appointment = Appointment::query()->sole();

    expect($appointment->starts_at->timezone('UTC')->format('Y-m-d H:i'))->toBe('2026-10-12 15:00')
        ->and(ClinicClock::toLocal($appointment->starts_at)->format('H:i'))->toBe('10:00')
        ->and((int) $appointment->dentist_id)->toBe((int) $ana->id)
        ->and((int) $appointment->room_id)->toBe((int) $room->id)
        ->and($appointment->status)->toBe(AppointmentStatus::Scheduled);
});

test('solape al crear muestra el error de hora y no guarda la cita', function () {
    $this->actingAs(agendaAdmin());
    $ana = agendaDentist('Dra. Ana');
    agendaBook(Patient::factory()->create(), $ana, '10:00', '11:00');

    Volt::test('pages.appointments.index')
        ->call('openNew', '2026-10-12', '10:30')
        ->call('pickPatient', Patient::factory()->create()->id)
        ->set('dentistId', (string) $ana->id)
        ->call('save')
        ->assertHasErrors(['start_time'])
        ->assertSet('dialogOpen', true);

    expect(Appointment::query()->count())->toBe(1);
});

test('arrastrar a un solape devuelve aviso y a un hueco libre mueve la cita', function () {
    $this->actingAs(agendaAdmin());
    $ana = agendaDentist('Dra. Ana');
    agendaBook(Patient::factory()->create(), $ana, '10:00', '11:00');
    $moved = agendaBook(Patient::factory()->create(), $ana, '11:00', '12:00');

    $component = Volt::test('pages.appointments.index')
        ->call('moveAppointment', $moved->id, '2026-10-12T10:30:00-05:00', '2026-10-12T11:30:00-05:00')
        ->assertReturned(fn (?string $message) => str_contains((string) $message, 'ya tiene una cita de 10:00 a 11:00'));

    expect(ClinicClock::toLocal($moved->refresh()->starts_at)->format('H:i'))->toBe('11:00');

    $component
        ->call('moveAppointment', $moved->id, '2026-10-12T12:00:00-05:00', '2026-10-12T13:00:00-05:00')
        ->assertReturned(null);

    expect(ClinicClock::toLocal($moved->refresh()->starts_at)->format('H:i'))->toBe('12:00')
        ->and(ClinicClock::toLocal($moved->ends_at)->format('H:i'))->toBe('13:00');
});

test('cancelar exige motivo y con motivo deja la cita cancelada', function () {
    $this->actingAs(agendaAdmin());
    $ana = agendaDentist('Dra. Ana');
    $appointment = agendaBook(Patient::factory()->create(), $ana, '10:00', '11:00');

    $component = Volt::test('pages.appointments.index')
        ->call('openAppointment', $appointment->id)
        ->call('cancelAppointment')
        ->assertHasErrors(['cancel_reason']);

    expect($appointment->refresh()->status)->toBe(AppointmentStatus::Scheduled);

    $component
        ->set('cancelReason', 'Paciente avisó')
        ->call('cancelAppointment')
        ->assertHasNoErrors()
        ->assertSet('dialogOpen', false);

    expect($appointment->refresh()->status)->toBe(AppointmentStatus::Cancelled)
        ->and($appointment->cancel_reason)->toBe('Paciente avisó');
});

test('transición inválida muestra error en estado y una válida cambia la cita', function () {
    $this->actingAs(agendaAdmin());
    $ana = agendaDentist('Dra. Ana');
    $appointment = agendaBook(Patient::factory()->create(), $ana, '10:00', '11:00');

    $component = Volt::test('pages.appointments.index')
        ->call('openAppointment', $appointment->id)
        ->call('transition', 'completed')
        ->assertHasErrors(['status']);

    expect($appointment->refresh()->status)->toBe(AppointmentStatus::Scheduled);

    $component->call('transition', 'confirmed')->assertHasNoErrors();

    expect($appointment->refresh()->status)->toBe(AppointmentStatus::Confirmed);
});

test('la alerta médica solo llega a quien tiene clinical.view', function () {
    $this->actingAs(agendaAdmin());
    $ana = agendaDentist('Dra. Ana');
    $patient = Patient::factory()->create();
    MedicalHistory::query()->create([
        'clinic_id' => 1,
        'patient_id' => $patient->id,
        'has_allergies' => true,
        'allergies' => 'Penicilina',
    ]);
    agendaBook($patient, $ana, '10:00', '11:00');

    // Dentista: tiene clinical.view.
    $this->actingAs($ana);
    Volt::test('pages.appointments.index')
        ->call('agendaFeed', ...agendaWeek())
        ->assertReturned(fn (array $feed) => $feed['events'][0]['extendedProps']['alert'] === true);

    // Recepción: ve el banner de riesgo (clinical.alerts.view), no el detalle clínico.
    $this->actingAs(agendaUser(UserRole::Receptionist));
    Volt::test('pages.appointments.index')
        ->call('agendaFeed', ...agendaWeek())
        ->assertReturned(fn (array $feed) => $feed['events'][0]['extendedProps']['alert'] === true);
});

test('el feed trae feriados como fondo y el horario del profesional al filtrarlo', function () {
    $admin = agendaAdmin();
    $this->actingAs($admin);
    $ana = agendaDentist('Dra. Ana');
    ScheduleException::query()->create([
        'clinic_id' => 1,
        'user_id' => null,
        'type' => ScheduleExceptionType::Holiday,
        'starts_at' => ClinicClock::fromLocal('2026-10-12', '00:00'),
        'ends_at' => ClinicClock::fromLocal('2026-10-13', '00:00'),
        'reason' => 'Día de prueba',
        'created_by' => $admin->id,
    ]);

    $component = Volt::test('pages.appointments.index')
        ->call('agendaFeed', ...agendaWeek())
        ->assertReturned(fn (array $feed) => collect($feed['events'])->contains(
            fn (array $event) => ($event['display'] ?? null) === 'background' && in_array('fc-closed--holiday', $event['classNames'], true),
        ));

    $component
        ->set('filterDentist', (string) $ana->id)
        ->call('agendaFeed', ...agendaWeek())
        ->assertReturned(fn (array $feed) => $feed['businessHours'] === [
            ['daysOfWeek' => [1], 'startTime' => '09:00', 'endTime' => '13:00'],
        ]);
});

function agendaAdmin(): User
{
    return User::query()->where('email', 'admin@consultorio.test')->firstOrFail();
}

function agendaUser(UserRole $role): User
{
    return User::factory()->create()->assignRole($role->value);
}

function agendaDentist(string $name): User
{
    $dentist = User::factory()->create(['name' => $name]);
    $dentist->assignRole(UserRole::Dentist->value);

    ProfessionalSchedule::query()->create([
        'clinic_id' => 1,
        'user_id' => $dentist->id,
        'weekday' => 1,
        'start_time' => '09:00:00',
        'end_time' => '13:00:00',
    ]);

    return $dentist;
}

/** Reserva vía servicio (mismas reglas que el resto); usar con sesión de admin. */
function agendaBook(Patient $patient, User $dentist, string $from, string $to): Appointment
{
    return app(AppointmentBookingService::class)->create([
        'patient_id' => $patient->id,
        'dentist_id' => $dentist->id,
        'starts_at' => ClinicClock::fromLocal('2026-10-12', $from),
        'ends_at' => ClinicClock::fromLocal('2026-10-12', $to),
    ]);
}

/** @return array{0: string, 1: string} */
function agendaWeek(): array
{
    return ['2026-10-11T00:00:00-05:00', '2026-10-18T00:00:00-05:00'];
}

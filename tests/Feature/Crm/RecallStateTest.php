<?php

use App\Actions\Patients\ArchivePatient;
use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\RecallChannel;
use App\Enums\RecallOutcome;
use App\Enums\RecallReason;
use App\Enums\RecallStatus;
use App\Enums\UserRole;
use App\Jobs\OpenDueRecallsJob;
use App\Jobs\SyncRecallFromAppointment;
use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\Patient;
use App\Models\Recall;
use App\Models\User;
use App\Services\RecallService;
use App\Support\ClinicClock;
use App\Support\ClinicContext;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);
    $this->actingAs($this->reception);
    ClinicContext::set((int) $this->reception->clinic_id);
    Mail::fake();
});

function makeAppointment(Patient $patient, User $dentist, string $ymd = '2026-11-15'): Appointment
{
    $start = CarbonImmutable::parse($ymd.' 15:00:00', ClinicClock::timezone())->utc();

    return Appointment::query()->create([
        'clinic_id' => $dentist->clinic_id,
        'public_code' => strtoupper(substr(bin2hex(random_bytes(4)), 0, 8)),
        'patient_id' => $patient->id,
        'dentist_id' => $dentist->id,
        'starts_at' => $start,
        'ends_at' => $start->addHour(),
        'status' => AppointmentStatus::Scheduled,
        'source' => AppointmentSource::Staff,
    ]);
}

test('snooze recorre el mes y vuelve a pendiente', function () {
    $patient = Patient::factory()->create();
    $recall = app(RecallService::class)->create([
        'patient_id' => $patient->id,
        'due_month' => '2026-11-01',
        'reason' => RecallReason::Checkup->value,
    ]);
    $recall->forceFill(['status' => RecallStatus::ContactedNoAnswer])->save();

    $updated = app(RecallService::class)->snooze($recall, 2, 'viaje', $this->reception->id);

    expect($updated->due_month->toDateString())->toBe('2027-01-01')
        ->and($updated->status)->toBe(RecallStatus::Pending)
        ->and($updated->reason_note)->toContain('pospuesto +2');
});

test('autoenlace cita cuando hay un solo recall activo', function () {
    $patient = Patient::factory()->create();
    $recall = app(RecallService::class)->create([
        'patient_id' => $patient->id,
        'due_month' => '2026-11-01',
        'reason' => RecallReason::Checkup->value,
    ]);
    $appointment = makeAppointment($patient, $this->reception);

    SyncRecallFromAppointment::dispatch((int) $appointment->clinic_id, $appointment->id, 'scheduled');

    expect($recall->refresh()->linked_appointment_id)->toBe($appointment->id)
        ->and($recall->status)->toBe(RecallStatus::ContactedScheduled);
});

test('autoenlace no actúa si hay dos recalls activos', function () {
    $patient = Patient::factory()->create();
    $svc = app(RecallService::class);
    $a = $svc->create([
        'patient_id' => $patient->id,
        'due_month' => '2026-10-01',
        'reason' => RecallReason::Hygiene->value,
    ]);
    $b = $svc->create([
        'patient_id' => $patient->id,
        'due_month' => '2026-11-01',
        'reason' => RecallReason::Checkup->value,
    ]);
    $appointment = makeAppointment($patient, $this->reception);

    $svc->autoLinkForAppointment($appointment);

    expect($a->refresh()->linked_appointment_id)->toBeNull()
        ->and($b->refresh()->linked_appointment_id)->toBeNull();
});

test('completar cita marca el recall enlazado como hecho', function () {
    $patient = Patient::factory()->create();
    $recall = app(RecallService::class)->create([
        'patient_id' => $patient->id,
        'due_month' => '2026-11-01',
        'reason' => RecallReason::Checkup->value,
    ]);
    $appointment = makeAppointment($patient, $this->reception);
    app(RecallService::class)->linkAppointment($recall, $appointment);

    SyncRecallFromAppointment::dispatch((int) $appointment->clinic_id, $appointment->id, 'completed');

    expect($recall->refresh()->status)->toBe(RecallStatus::Done)
        ->and($recall->completed_at)->not->toBeNull();
});

test('cancelar cita desenlaza y vuelve a pendiente', function () {
    $patient = Patient::factory()->create();
    $recall = app(RecallService::class)->create([
        'patient_id' => $patient->id,
        'due_month' => '2026-11-01',
        'reason' => RecallReason::Checkup->value,
    ]);
    $appointment = makeAppointment($patient, $this->reception);
    app(RecallService::class)->linkAppointment($recall, $appointment);

    SyncRecallFromAppointment::dispatch((int) $appointment->clinic_id, $appointment->id, 'cancelled');

    expect($recall->refresh()->linked_appointment_id)->toBeNull()
        ->and($recall->status)->toBe(RecallStatus::Pending);
});

test('archivar paciente pasa recalls activos a revisar', function () {
    $patient = Patient::factory()->create();
    $recall = app(RecallService::class)->create([
        'patient_id' => $patient->id,
        'due_month' => '2026-11-01',
        'reason' => RecallReason::Checkup->value,
    ]);

    app(ArchivePatient::class)->execute($patient, $this->reception);

    expect($recall->refresh()->status)->toBe(RecallStatus::NeedsReview);
});

test('intento registra canal sin enviar correo', function () {
    $patient = Patient::factory()->create();
    $recall = app(RecallService::class)->create([
        'patient_id' => $patient->id,
        'due_month' => ClinicClock::today()->startOfMonth()->toDateString(),
        'reason' => RecallReason::Checkup->value,
    ]);

    app(RecallService::class)->logAttempt($recall, [
        'channel' => RecallChannel::Email->value,
        'outcome' => RecallOutcome::NoAnswer->value,
        'note' => 'interfaz lista, sin SMTP',
    ], $this->reception->id);

    Mail::assertNothingOutgoing();
    expect($recall->refresh()->status)->toBe(RecallStatus::ContactedNoAnswer)
        ->and($recall->contact_attempt_count)->toBe(1);
});

test('estadisticas del tablero cuentan vencidos del mes', function () {
    $patient = Patient::factory()->create();
    app(RecallService::class)->create([
        'patient_id' => $patient->id,
        'due_month' => ClinicClock::today()->startOfMonth()->toDateString(),
        'reason' => RecallReason::Checkup->value,
    ]);

    $stats = app(RecallService::class)->dashboardStats();

    expect($stats['due_this_month'])->toBe(1)
        ->and($stats)->toHaveKeys(['due_this_week', 'overdue', 'scheduled_this_month', 'completed_this_month', 'conversion_rate']);
});

test('recepcion pospone desde la lista mensual', function () {
    $patient = Patient::factory()->create(['first_names' => 'Luz', 'paternal_surname' => 'Quispe']);
    $recall = app(RecallService::class)->create([
        'patient_id' => $patient->id,
        'due_month' => ClinicClock::today()->startOfMonth()->toDateString(),
        'reason' => RecallReason::Checkup->value,
    ]);

    Volt::test('pages.recalls.index', ['tab' => 'lista'])
        ->call('snoozeRecall', $recall->id, 1)
        ->assertHasNoErrors();

    expect($recall->refresh()->due_month->toDateString())
        ->toBe(ClinicClock::today()->startOfMonth()->addMonthsNoOverflow(1)->toDateString());
});

test('el job diario abre un recall para un vencido de secuencia', function () {
    $today = ClinicClock::today();
    $patient = Patient::factory()->create([
        'last_visit_on' => $today->subMonthsNoOverflow(6)->toDateString(),
        'do_not_contact' => false,
    ]);

    OpenDueRecallsJob::dispatch((int) $this->reception->clinic_id);

    expect(Recall::query()->where('patient_id', $patient->id)->count())->toBe(1);
});

test('el job diario no deshace un snooze', function () {
    $today = ClinicClock::today();
    $patient = Patient::factory()->create([
        'last_visit_on' => $today->subMonthsNoOverflow(6)->toDateString(),
        'do_not_contact' => false,
    ]);
    $svc = app(RecallService::class);
    $svc->openDueForClinic((int) $this->reception->clinic_id);
    $recall = Recall::query()->where('patient_id', $patient->id)->sole();
    $svc->snooze($recall, 2, null, $this->reception->id);
    $snoozedTo = $recall->refresh()->due_month->toDateString();

    $created = $svc->openDueForClinic((int) $this->reception->clinic_id);

    expect($created)->toBe(0)
        ->and(Recall::query()->where('patient_id', $patient->id)->count())->toBe(1)
        ->and($recall->refresh()->due_month->toDateString())->toBe($snoozedTo);
});

test('el job diario no reabre un recall cancelado ni rechazado del mismo ciclo', function () {
    $today = ClinicClock::today();
    $cancelled = Patient::factory()->create([
        'last_visit_on' => $today->subMonthsNoOverflow(6)->toDateString(),
        'do_not_contact' => false,
    ]);
    $declined = Patient::factory()->create([
        'last_visit_on' => $today->subMonthsNoOverflow(6)->toDateString(),
        'do_not_contact' => false,
    ]);
    $svc = app(RecallService::class);
    expect($svc->openDueForClinic((int) $this->reception->clinic_id))->toBe(2);

    $svc->cancel(Recall::query()->where('patient_id', $cancelled->id)->sole(), 'ya no viene');
    $svc->logAttempt(Recall::query()->where('patient_id', $declined->id)->sole(), [
        'channel' => RecallChannel::Phone->value,
        'outcome' => RecallOutcome::Declined->value,
    ], $this->reception->id);

    expect($svc->openDueForClinic((int) $this->reception->clinic_id))->toBe(0)
        ->and(Recall::query()->whereIn('patient_id', [$cancelled->id, $declined->id])->count())->toBe(2);
});

test('openDueForClinic no deja el contexto de clinica cambiado', function () {
    ClinicContext::clear();

    app(RecallService::class)->openDueForClinic((int) $this->reception->clinic_id);

    expect(ClinicContext::id())->toBeNull();
});

test('no se registran intentos ni se pospone un recall cerrado', function (RecallStatus $closed) {
    $patient = Patient::factory()->create();
    $svc = app(RecallService::class);
    $recall = $svc->create([
        'patient_id' => $patient->id,
        'due_month' => ClinicClock::today()->startOfMonth()->toDateString(),
        'reason' => RecallReason::Checkup->value,
    ]);
    $recall->forceFill(['status' => $closed])->save();

    expect(fn () => $svc->logAttempt($recall, [
        'channel' => RecallChannel::Whatsapp->value,
        'outcome' => RecallOutcome::Scheduled->value,
    ], $this->reception->id))->toThrow(ValidationException::class)
        ->and(fn () => $svc->snooze($recall, 1))->toThrow(ValidationException::class)
        ->and($recall->refresh()->status)->toBe($closed)
        ->and($recall->contact_attempt_count)->toBe(0);
})->with([
    'hecho' => [RecallStatus::Done],
    'cancelado' => [RecallStatus::Cancelled],
]);

test('el intento agendado solo enlaza citas del mismo paciente', function () {
    $patient = Patient::factory()->create();
    $other = Patient::factory()->create();
    $svc = app(RecallService::class);
    $recall = $svc->create([
        'patient_id' => $patient->id,
        'due_month' => ClinicClock::today()->startOfMonth()->toDateString(),
        'reason' => RecallReason::Checkup->value,
    ]);
    $foreign = makeAppointment($other, $this->reception);

    expect(fn () => $svc->logAttempt($recall, [
        'channel' => RecallChannel::Phone->value,
        'outcome' => RecallOutcome::Scheduled->value,
        'linked_appointment_id' => $foreign->id,
    ], $this->reception->id))->toThrow(ValidationException::class)
        ->and($recall->refresh()->linked_appointment_id)->toBeNull();
});

test('la lista mensual ordena por prioridad alta, normal, baja', function () {
    $svc = app(RecallService::class);
    $month = ClinicClock::today()->startOfMonth()->toDateString();
    foreach (['low' => 'PrioBaja', 'high' => 'PrioAlta', 'normal' => 'PrioNormal'] as $priority => $surname) {
        $svc->create([
            'patient_id' => Patient::factory()->create(['paternal_surname' => $surname])->id,
            'due_month' => $month,
            'reason' => RecallReason::Checkup->value,
            'priority' => $priority,
        ]);
    }

    Volt::test('pages.recalls.index', ['tab' => 'lista'])
        ->assertSeeInOrder(['PrioAlta', 'PrioNormal', 'PrioBaja']);
});

test('la lista rechaza canal o resultado inválido con 422', function () {
    $patient = Patient::factory()->create();
    $recall = app(RecallService::class)->create([
        'patient_id' => $patient->id,
        'due_month' => ClinicClock::today()->startOfMonth()->toDateString(),
        'reason' => RecallReason::Checkup->value,
    ]);

    Volt::test('pages.recalls.index', ['tab' => 'lista'])
        ->call('logAttempt', $recall->id, 'paloma', 'scheduled')
        ->assertStatus(422);
});

test('recalls:open-due encola el job por clinica', function () {
    Queue::fake();
    Artisan::call('recalls:open-due');
    Queue::assertPushed(OpenDueRecallsJob::class);
});

test('no muestra recalls de otra clinica', function () {
    $other = Clinic::query()->create(['trade_name' => 'Otra']);
    $patient = Patient::factory()->create([
        'clinic_id' => $other->id,
        'paternal_surname' => 'AjenoRecall',
    ]);
    ClinicContext::set($other->id);
    Recall::query()->create([
        'clinic_id' => $other->id,
        'patient_id' => $patient->id,
        'due_month' => ClinicClock::today()->startOfMonth()->toDateString(),
        'reason' => RecallReason::Checkup,
        'priority' => 'normal',
        'status' => RecallStatus::Pending,
    ]);
    ClinicContext::set((int) $this->reception->clinic_id);

    $this->get(route('recalls.index', ['tab' => 'lista']))
        ->assertOk()
        ->assertDontSee('AjenoRecall');
});

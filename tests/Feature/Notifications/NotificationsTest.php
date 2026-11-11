<?php

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\NotificationEvent;
use App\Enums\QuoteStatus;
use App\Enums\RecallReason;
use App\Enums\RecallStatus;
use App\Enums\UserRole;
use App\Jobs\SendNotificationEmail;
use App\Mail\NotificationMail;
use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\MessageTemplate;
use App\Models\NotificationLog;
use App\Models\Patient;
use App\Models\Quote;
use App\Models\Recall;
use App\Models\User;
use App\Services\NotificationService;
use App\Support\ClinicContext;
use App\Support\NotificationSettings;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::query()->where('email', 'admin@consultorio.test')->first();
    $this->actingAs($this->admin);
    ClinicContext::set((int) $this->admin->clinic_id);
    Carbon::setTestNow(Carbon::parse('2026-11-10 09:00:00', 'America/Lima'));
});

afterEach(function () {
    Carbon::setTestNow();
});

/** @param  array<string, bool>  $events */
function notifSettings(bool $enabled = true, array $events = [], array $smtp = []): void
{
    NotificationSettings::save(Clinic::query()->findOrFail(1), $enabled, $events, $smtp);
}

function notifPatient(array $attributes = []): Patient
{
    return Patient::factory()->create([
        'first_names' => 'Rosa María',
        'email' => 'rosa@example.test',
        'email_opt_in' => true,
        ...$attributes,
    ]);
}

function notifAppointment(Patient $patient, string $startsAt = '2026-11-12 10:00:00', array $attributes = []): Appointment
{
    $start = Carbon::parse($startsAt, 'America/Lima')->utc();

    return Appointment::query()->create([
        'clinic_id' => 1,
        'public_code' => strtoupper(substr(bin2hex(random_bytes(4)), 0, 8)),
        'patient_id' => $patient->id,
        'dentist_id' => test()->admin->id,
        'starts_at' => $start,
        'ends_at' => $start->copy()->addHour(),
        'status' => AppointmentStatus::Scheduled,
        'source' => AppointmentSource::Staff,
        ...$attributes,
    ]);
}

function notifRecall(Patient $patient, string $dueMonth, array $attributes = []): Recall
{
    return Recall::query()->create([
        'clinic_id' => 1,
        'patient_id' => $patient->id,
        'due_month' => $dueMonth,
        'reason' => RecallReason::Checkup,
        'priority' => 'normal',
        'status' => RecallStatus::Pending,
        ...$attributes,
    ]);
}

test('con las notificaciones apagadas (por defecto) no se registra ni se envía nada', function () {
    Mail::fake();

    notifAppointment(notifPatient());

    expect(NotificationLog::query()->count())->toBe(0);
    Mail::assertNothingSent();
});

test('cita creada envía correo y deja bitácora enviada', function () {
    Mail::fake();
    notifSettings();

    notifAppointment(notifPatient());

    Mail::assertSent(NotificationMail::class, fn (NotificationMail $mail) => $mail->hasTo('rosa@example.test'));
    $log = NotificationLog::query()->sole();
    expect($log->event)->toBe(NotificationEvent::AppointmentCreated->value)
        ->and($log->status)->toBe(NotificationLog::SENT)
        ->and($log->recipient)->toBe('rosa@example.test');
});

test('el alta de cita encola el job en la cola sin enviar de inmediato', function () {
    Queue::fake();
    notifSettings();

    notifAppointment(notifPatient());

    Queue::assertPushed(SendNotificationEmail::class, 1);
    expect(NotificationLog::query()->sole()->status)->toBe(NotificationLog::QUEUED);
});

test('reprogramar y cancelar disparan su evento', function () {
    Mail::fake();
    notifSettings();
    $appointment = notifAppointment(notifPatient());

    $appointment->update(['starts_at' => Carbon::parse('2026-11-13 11:00:00', 'America/Lima')->utc(), 'ends_at' => Carbon::parse('2026-11-13 12:00:00', 'America/Lima')->utc()]);
    $appointment->update(['status' => AppointmentStatus::Cancelled]);

    expect(NotificationLog::query()->orderBy('id')->pluck('event')->all())->toBe([
        NotificationEvent::AppointmentCreated->value,
        NotificationEvent::AppointmentRescheduled->value,
        NotificationEvent::AppointmentCancelled->value,
    ]);
});

test('un evento desactivado en ajustes no se envía', function () {
    Mail::fake();
    notifSettings(true, [NotificationEvent::AppointmentCreated->value => false]);

    notifAppointment(notifPatient());

    expect(NotificationLog::query()->count())->toBe(0);
    Mail::assertNothingSent();
});

test('paciente sin autorización, sin correo o no contactar queda omitido sin enviar', function (array $attributes, string $reason) {
    Mail::fake();
    notifSettings();

    notifAppointment(notifPatient($attributes));

    $log = NotificationLog::query()->sole();
    expect($log->status)->toBe(NotificationLog::SKIPPED)
        ->and($log->error)->toBe($reason)
        ->and($log->recipient)->toBeNull();
    Mail::assertNothingSent();
})->with([
    'opt-out' => [['email_opt_in' => false], 'Paciente no desea correos.'],
    'sin correo' => [['email' => null], 'Paciente sin correo.'],
    'no contactar' => [['do_not_contact' => true], 'Paciente marcado como no contactar.'],
]);

test('plantilla desactivada en Mensajes no genera correo', function () {
    Mail::fake();
    notifSettings();
    MessageTemplate::query()->create([
        'key' => 'appointment_created',
        'name' => 'Cita creada',
        'category' => 'recordatorio',
        'body' => 'Hola {paciente}',
        'is_active' => false,
    ]);

    notifAppointment(notifPatient());

    expect(NotificationLog::query()->count())->toBe(0);
});

test('presupuesto enviado dispara el correo', function () {
    Mail::fake();
    notifSettings();
    $patient = notifPatient();
    $quote = Quote::factory()->create(['patient_id' => $patient->id, 'status' => QuoteStatus::Draft, 'accepted_at' => null]);

    $quote->update(['status' => QuoteStatus::Sent]);

    expect(NotificationLog::query()->sole()->event)->toBe(NotificationEvent::QuoteSent->value);
    Mail::assertSent(NotificationMail::class, 1);
});

test('control creado a futuro avisa y uno ya vencido no avisa al crearse', function () {
    Mail::fake();
    notifSettings();
    $patient = notifPatient();

    notifRecall($patient, '2026-11-01');
    expect(NotificationLog::query()->count())->toBe(0);

    notifRecall($patient, '2027-02-01');
    expect(NotificationLog::query()->sole()->event)->toBe(NotificationEvent::RecallCreated->value);
});

test('el comando avisa controles vencidos una sola vez', function () {
    Mail::fake();
    notifSettings();
    notifRecall(notifPatient(), '2026-11-01');

    Artisan::call('notifications:send-reminders');
    Artisan::call('notifications:send-reminders');

    expect(NotificationLog::query()->where('event', NotificationEvent::RecallDue->value)->count())->toBe(1);
    Mail::assertSent(NotificationMail::class, 1);
});

test('recordatorio de 24 h: una vez, solo citas próximas y no recién creadas', function () {
    Mail::fake();
    notifSettings(true, [
        NotificationEvent::AppointmentCreated->value => false,
        NotificationEvent::AppointmentRescheduled->value => false,
    ]);
    $patient = notifPatient();
    $old = Carbon::now()->subHours(5);

    $soon = notifAppointment($patient, '2026-11-10 18:00:00', ['created_at' => $old]);
    notifAppointment($patient, '2026-11-14 10:00:00', ['created_at' => $old]); // fuera de las 24 h
    notifAppointment($patient, '2026-11-10 20:00:00'); // recién creada (< 2 h)

    Artisan::call('notifications:send-reminders');
    Artisan::call('notifications:send-reminders');

    $logs = NotificationLog::query()->where('event', NotificationEvent::AppointmentReminder->value)->get();
    expect($logs)->toHaveCount(1)
        ->and((int) $logs->first()->notifiable_id)->toBe($soon->id)
        ->and($soon->fresh()->reminder_sent_at)->not->toBeNull();
    Mail::assertSent(NotificationMail::class, 1);
});

test('los correos de otra clínica no se mezclan', function () {
    Mail::fake();
    notifSettings();
    $other = Clinic::query()->create(['trade_name' => 'Otra clínica', 'legal_name' => 'Otra SAC']);
    ClinicContext::set((int) $other->id);
    $patient = Patient::factory()->create(['clinic_id' => $other->id, 'email' => 'otra@example.test']);
    ClinicContext::set(1);

    // La otra clínica nunca activó notificaciones: su evento no genera nada.
    app(NotificationService::class)->recallEvent(
        NotificationEvent::RecallCreated,
        new Recall(['clinic_id' => $other->id, 'patient_id' => $patient->id, 'due_month' => '2027-02-01']),
    );

    expect(NotificationLog::query()->withoutGlobalScopes()->where('clinic_id', $other->id)->count())->toBe(0);
});

test('enlace de WhatsApp manual usa la plantilla y el celular del paciente', function () {
    $patient = notifPatient(['phone_e164' => '+51987654321']);

    $url = app(NotificationService::class)->whatsappLink($patient, 'appointment_created', ['cuando' => '12/11/2026 10:00']);

    expect($url)->toStartWith('https://wa.me/51987654321')
        ->and(urldecode((string) $url))->toContain('Rosa');
});

test('la contraseña SMTP se guarda cifrada y vacío conserva la anterior', function () {
    notifSettings(true, [], ['host' => 'smtp.example.test', 'password' => 'secreto-123']);
    $stored = Clinic::query()->find(1)->settings['notifications']['smtp']['password'];

    expect($stored)->not->toBe('secreto-123')
        ->and(NotificationSettings::for(Clinic::query()->find(1))->smtp()['password'])->toBe('secreto-123');

    notifSettings(true, [], ['host' => 'smtp.example.test', 'password' => '']);

    expect(NotificationSettings::for(Clinic::query()->find(1))->smtp()['password'])->toBe('secreto-123');
});

test('la pantalla de ajustes guarda y nunca muestra la contraseña', function () {
    Volt::test('pages.settings.notifications.index')
        ->set('enabled', true)
        ->set('host', 'smtp.example.test')
        ->set('password', 'secreto-xyz')
        ->set('from_address', 'clinica@example.test')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('password', '')
        ->assertSet('hasPassword', true)
        ->assertDontSee('secreto-xyz');

    $settings = NotificationSettings::for(Clinic::query()->find(1));
    expect($settings->enabled())->toBeTrue()
        ->and($settings->smtp()['host'])->toBe('smtp.example.test');
});

test('permisos: recepción ve la bitácora pero no guarda; asistente no entra', function () {
    $reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);
    $this->actingAs($reception);
    $this->get(route('settings.notifications.index'))->assertOk();
    Volt::test('pages.settings.notifications.index')->call('save')->assertForbidden();

    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);
    $this->actingAs($assistant);
    $this->get(route('settings.notifications.index'))->assertForbidden();
});

test('el comando está programado cada hora', function () {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn ($event) => str_contains((string) $event->command, 'notifications:send-reminders'));

    expect($events)->toHaveCount(1)
        ->and($events->first()->expression)->toBe('0 * * * *');
});

test('la casilla de correo del paciente se respeta en el formulario', function () {
    $patient = notifPatient();

    Volt::test('pages.patients.form', ['patient' => $patient])
        ->assertSet('email_opt_in', true)
        ->set('email_opt_in', false)
        ->set('data_consent', true)
        ->set('birth_date', '1990-01-01')
        ->call('save')
        ->assertHasNoErrors();

    expect($patient->fresh()->email_opt_in)->toBeFalse();
});

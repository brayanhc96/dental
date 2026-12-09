<?php

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\CommunicationStatus;
use App\Enums\MessageTemplateCategory;
use App\Enums\NotificationType;
use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\CommunicationMessage;
use App\Models\MessageTemplate;
use App\Models\Patient;
use App\Models\User;
use App\Services\NotificationGateway;
use App\Services\NotificationSettingsService;
use App\Services\NotificationTriggers;
use App\Services\RecallService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\Permissions\NotificationsPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Livewire\Volt\Volt;
use Symfony\Component\Mailer\SentMessage;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(NotificationsPermissionsSeeder::class);
    Carbon::setTestNow(Carbon::parse('2026-10-12 08:00:00', 'America/Lima'));

    $this->admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->actingAs($this->admin);
    $this->dentist = User::factory()->create(['name' => 'Dra. Ana Quispe']);
    $this->patient = Patient::factory()->create(['first_names' => 'Rosa', 'paternal_surname' => 'Díaz', 'email' => 'rosa@example.pe']);
});

afterEach(function () {
    Carbon::setTestNow();
});

function notifAppointment(Patient $patient, User $dentist, string $startsLocal, AppointmentStatus $status = AppointmentStatus::Scheduled): Appointment
{
    $start = CarbonImmutable::parse($startsLocal, 'America/Lima')->utc();

    return Appointment::query()->create([
        'clinic_id' => 1,
        'public_code' => Str::upper(Str::random(8)),
        'patient_id' => $patient->id,
        'dentist_id' => $dentist->id,
        'starts_at' => $start,
        'ends_at' => $start->addMinutes(30),
        'status' => $status,
        'source' => AppointmentSource::Staff,
        'reason' => 'Limpieza dental',
    ]);
}

/** @return list<SentMessage> */
function notifSentMails(): array
{
    return array_values(iterator_to_array(app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()));
}

function notifMessages(string $type): Collection
{
    return CommunicationMessage::query()->where('template_key', $type)->get();
}

test('agendar una cita futura envía la confirmación por correo con fecha en hora de Lima', function () {
    $appointment = notifAppointment($this->patient, $this->dentist, '2026-10-15 10:30');

    $messages = notifMessages('appointment_confirmation');
    expect($messages)->toHaveCount(1);
    $message = $messages->first();

    expect($message->status)->toBe(CommunicationStatus::Sent)
        ->and($message->to_address)->toBe('rosa@example.pe')
        ->and($message->patient_id)->toBe($this->patient->id)
        ->and($message->attempts)->toBe(1)
        ->and($message->dedup_key)->toBe('appointment_confirmation:'.$appointment->id)
        ->and($message->triggered_by_event)->toBe('appointment.scheduled')
        ->and($message->subject)->toBe('Su cita en Consultorio está agendada')
        ->and($message->body_text)->toContain('15/10/2026 a las 10:30')
        ->and($message->body_text)->toContain('Dra. Ana Quispe')
        ->and($message->body_text)->toContain('Limpieza dental')
        ->and($message->sent_at)->not->toBeNull();

    $mails = notifSentMails();
    expect($mails)->toHaveCount(1)
        ->and($mails[0]->getOriginalMessage()->getSubject())->toBe('Su cita en Consultorio está agendada')
        ->and($mails[0]->getOriginalMessage()->getTo()[0]->getAddress())->toBe('rosa@example.pe');
});

test('cita pasada o solicitud del portal no envían confirmación; aceptar la solicitud sí', function () {
    notifAppointment($this->patient, $this->dentist, '2026-10-01 10:00');
    $requested = notifAppointment($this->patient, $this->dentist, '2026-10-20 09:00', AppointmentStatus::Requested);

    expect(notifMessages('appointment_confirmation'))->toHaveCount(0);

    $requested->update(['status' => AppointmentStatus::Scheduled]);
    $requested->update(['status' => AppointmentStatus::Confirmed]);

    expect(notifMessages('appointment_confirmation'))->toHaveCount(1);
});

test('cancelar una cita futura envía el aviso de cancelación una sola vez', function () {
    $appointment = notifAppointment($this->patient, $this->dentist, '2026-10-15 10:30');
    $appointment->update(['status' => AppointmentStatus::Cancelled, 'cancelled_at' => now()]);
    $appointment->update(['notes' => 'otra edición']);

    $cancelled = notifMessages('appointment_cancelled');
    expect($cancelled)->toHaveCount(1)
        ->and($cancelled->first()->status)->toBe(CommunicationStatus::Sent)
        ->and($cancelled->first()->triggered_by_event)->toBe('appointment.cancelled');
});

test('paciente sin correo o marcado «no contactar» deja fila omitida con el motivo', function () {
    $noEmail = Patient::factory()->create(['email' => null]);
    $blocked = Patient::factory()->create(['email' => 'no@example.pe', 'do_not_contact' => true]);

    notifAppointment($noEmail, $this->dentist, '2026-10-15 10:00');
    notifAppointment($blocked, $this->dentist, '2026-10-15 11:00');

    $rows = notifMessages('appointment_confirmation')->keyBy('patient_id');
    expect($rows[$noEmail->id]->status)->toBe(CommunicationStatus::Skipped)
        ->and($rows[$noEmail->id]->error_message)->toBe('no_viable_channel')
        ->and($rows[$blocked->id]->status)->toBe(CommunicationStatus::Skipped)
        ->and($rows[$blocked->id]->error_message)->toBe('do_not_contact')
        ->and(notifSentMails())->toHaveCount(0);
});

test('«no contactar» bloquea incluso el envío forzado', function () {
    $this->patient->update(['do_not_contact' => true]);

    $message = app(NotificationGateway::class)->enqueue(1, NotificationType::AppointmentReminder, $this->patient, ['paciente' => 'Rosa'], force: true);

    expect($message->status)->toBe(CommunicationStatus::Skipped)
        ->and($message->error_message)->toBe('do_not_contact');
});

test('preferencias del paciente: sin correos o sin un tipo concreto se omite', function () {
    $service = app(NotificationSettingsService::class);
    $service->updatePreferences($this->patient, true, ['appointment_confirmation' => false]);

    notifAppointment($this->patient, $this->dentist, '2026-10-15 10:00');
    expect(notifMessages('appointment_confirmation')->first()->error_message)->toBe('patient_opted_out_of_appointment_confirmation');

    $service->updatePreferences($this->patient, false, []);
    app(NotificationGateway::class)->enqueue(1, NotificationType::AppointmentReminder, $this->patient, []);
    expect(notifMessages('appointment_reminder')->first()->error_message)->toBe('patient_opted_out')
        ->and(notifSentMails())->toHaveCount(0);
});

test('ajustes de la clínica: tipo desactivado o sin envío automático se omite', function () {
    $service = app(NotificationSettingsService::class);
    $service->updateClinicSettings(1, [
        'appointment_confirmation' => ['enabled' => false],
        'appointment_cancelled' => ['auto_send' => false],
    ]);

    $appointment = notifAppointment($this->patient, $this->dentist, '2026-10-15 10:00');
    $appointment->update(['status' => AppointmentStatus::Cancelled]);

    expect(notifMessages('appointment_confirmation')->first()->error_message)->toBe('disabled_at_clinic_level')
        ->and(notifMessages('appointment_cancelled')->first()->error_message)->toBe('manual_send_required');
});

test('la misma clave no deja dos avisos', function () {
    $gateway = app(NotificationGateway::class);

    $first = $gateway->enqueue(1, NotificationType::AppointmentReminder, $this->patient, ['paciente' => 'Rosa'], dedupKey: 'appointment_reminder:99');
    $second = $gateway->enqueue(1, NotificationType::AppointmentReminder, $this->patient, ['paciente' => 'Rosa'], dedupKey: 'appointment_reminder:99');

    expect($first)->not->toBeNull()
        ->and($second)->toBeNull()
        ->and(notifMessages('appointment_reminder'))->toHaveCount(1);
});

test('una plantilla de la clínica reemplaza el texto; desactivada, el correo no sale', function () {
    MessageTemplate::query()->create([
        'key' => 'email_appointment_confirmation',
        'name' => 'Correo de confirmación',
        'category' => MessageTemplateCategory::Recordatorio,
        'body' => 'Estimada {paciente}, la esperamos el {cuando}.',
        'is_active' => true,
    ]);

    notifAppointment($this->patient, $this->dentist, '2026-10-15 10:00');
    expect(notifMessages('appointment_confirmation')->first()->body_text)->toBe('Estimada Rosa Díaz, la esperamos el 15/10/2026 a las 10:00.');

    MessageTemplate::query()->where('key', 'email_appointment_confirmation')->update(['is_active' => false]);
    notifAppointment($this->patient, $this->dentist, '2026-10-16 10:00');
    expect(notifMessages('appointment_confirmation')->pluck('error_message')->filter()->values()->all())->toBe(['template_disabled']);
});

test('crear un recall envía el aviso de control con el mes en español, una sola vez', function () {
    $recalls = app(RecallService::class);
    $recall = $recalls->create(['patient_id' => $this->patient->id, 'due_month' => '2027-03-01', 'reason' => 'hygiene']);
    $recalls->create(['patient_id' => $this->patient->id, 'due_month' => '2027-04-01', 'reason' => 'hygiene']);

    $messages = notifMessages('recall_reminder');
    expect($messages)->toHaveCount(1);
    $message = $messages->first();

    expect($message->status)->toBe(CommunicationStatus::Sent)
        ->and($message->dedup_key)->toBe('recall_reminder:'.$recall->id)
        ->and($message->triggered_by_event)->toBe('recall.created')
        ->and($message->body_text)->toContain('marzo de 2027')
        ->and($message->body_text)->toContain('control (higiene)')
        ->and($message->subject)->toBe('Le toca su control en Consultorio');
});

test('barrido de recordatorios: solo citas dentro de las horas configuradas, sin duplicar', function () {
    $soon = notifAppointment($this->patient, $this->dentist, '2026-10-12 18:00');
    $later = notifAppointment($this->patient, $this->dentist, '2026-10-13 14:00');
    notifAppointment($this->patient, $this->dentist, '2026-10-12 19:00', AppointmentStatus::Cancelled);

    $triggers = app(NotificationTriggers::class);
    expect($triggers->sweepAppointmentReminders())->toBe(1)
        ->and($triggers->sweepAppointmentReminders())->toBe(0);

    $reminders = notifMessages('appointment_reminder');
    expect($reminders)->toHaveCount(1)
        ->and($reminders->first()->dedup_key)->toBe('appointment_reminder:'.$soon->id)
        ->and($reminders->first()->status)->toBe(CommunicationStatus::Sent)
        ->and($soon->fresh()->reminder_sent_at)->not->toBeNull()
        ->and($later->fresh()->reminder_sent_at)->toBeNull();

    app(NotificationSettingsService::class)->updateClinicSettings(1, ['appointment_reminder' => ['hours_before' => 48]]);
    expect($triggers->sweepAppointmentReminders())->toBe(1);

    app(NotificationSettingsService::class)->updateClinicSettings(1, ['appointment_reminder' => ['enabled' => false]]);
    notifAppointment($this->patient, $this->dentist, '2026-10-12 17:00');
    expect($triggers->sweepAppointmentReminders())->toBe(0);
});

test('un fallo del correo queda «fallido» con espera creciente y se reintenta hasta el máximo', function () {
    Mail::shouldReceive('raw')->once()->andThrow(new RuntimeException('SMTP caído'));
    $message = app(NotificationGateway::class)->enqueue(1, NotificationType::AppointmentReminder, $this->patient, ['paciente' => 'Rosa']);
    $message->refresh();

    expect($message->status)->toBe(CommunicationStatus::Failed)
        ->and($message->attempts)->toBe(1)
        ->and($message->error_message)->toBe('SMTP caído')
        ->and($message->next_attempt_at->diffInSeconds(now()->addMinute(), true))->toBeLessThan(2);

    $gateway = app(NotificationGateway::class);
    expect($gateway->dispatchDue())->toBe(0);

    Carbon::setTestNow(now()->addMinutes(1)->addSecond());
    Mail::shouldReceive('raw')->once()->andThrow(new RuntimeException('SMTP caído'));
    expect($gateway->dispatchDue())->toBe(1);
    $message->refresh();
    expect($message->attempts)->toBe(2)
        ->and($message->next_attempt_at->diffInSeconds(now()->addMinutes(2), true))->toBeLessThan(2);

    $message->forceFill(['attempts' => 5, 'next_attempt_at' => null])->save();
    expect($gateway->dispatchDue())->toBe(0);

    Mail::shouldReceive('raw')->once()->andReturnNull();
    expect($gateway->retry($message))->toBeTrue();
    expect($message->fresh()->status)->toBe(CommunicationStatus::Sent)
        ->and($message->fresh()->attempts)->toBe(6);
});

test('si el aviso falla por dentro, la cita igual se guarda', function () {
    app()->bind(NotificationGateway::class, fn () => throw new RuntimeException('boom'));

    $appointment = DB::transaction(fn () => notifAppointment($this->patient, $this->dentist, '2026-10-15 10:00'));

    expect(Appointment::query()->whereKey($appointment->id)->exists())->toBeTrue()
        ->and(CommunicationMessage::query()->count())->toBe(0);
});

test('los comandos programados corren sin error', function () {
    notifAppointment($this->patient, $this->dentist, '2026-10-12 18:00');

    $this->artisan('notifications:appointment-reminders')->assertSuccessful();
    $this->artisan('notifications:dispatch')->assertSuccessful();

    expect(notifMessages('appointment_reminder')->first()->status)->toBe(CommunicationStatus::Sent);
});

test('pantalla de ajustes: admin guarda y valida las horas; el registro filtra por estado y tipo', function () {
    Volt::test('pages.settings.notifications.index')
        ->set('settings.appointment_reminder.hours_before', 0)
        ->call('save')
        ->assertHasErrors('settings.appointment_reminder.hours_before')
        ->set('settings.appointment_reminder.hours_before', 12)
        ->set('settings.recall_reminder.enabled', false)
        ->call('save')
        ->assertHasNoErrors();

    $saved = app(NotificationSettingsService::class)->clinicSettings(1);
    expect($saved['appointment_reminder']['hours_before'])->toBe(12)
        ->and($saved['recall_reminder']['enabled'])->toBeFalse();

    notifAppointment($this->patient, $this->dentist, '2026-10-15 10:00');
    notifAppointment(Patient::factory()->create(['email' => null, 'first_names' => 'Luis', 'paternal_surname' => 'Sinmail']), $this->dentist, '2026-10-15 11:00');

    Volt::test('pages.settings.notifications.index')
        ->call('selectTab', 'registro')
        ->assertSee('Registro de envíos')
        ->assertSee('Rosa')
        ->assertSee('Luis')
        ->set('status', 'skipped')
        ->assertSee('El paciente no tiene correo')
        ->assertDontSee('rosa@example.pe')
        ->set('status', '')
        ->set('type', 'recall_reminder')
        ->assertSee('No hay envíos con estos filtros');
});

test('el registro solo muestra envíos de la propia clínica', function () {
    $other = Clinic::query()->create(['trade_name' => 'Otra clínica']);
    $foreign = CommunicationMessage::query()->withoutGlobalScope('clinic')->create([
        'clinic_id' => $other->id,
        'to_address' => 'ajeno@example.pe',
        'template_key' => 'appointment_reminder',
        'status' => CommunicationStatus::Sent,
    ]);

    expect(CommunicationMessage::query()->whereKey($foreign->id)->exists())->toBeFalse();

    Volt::test('pages.settings.notifications.index')
        ->call('selectTab', 'registro')
        ->assertDontSee('ajeno@example.pe');
});

test('recepción ve los ajustes pero no los cambia ni ve el registro', function () {
    $reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);
    $this->actingAs($reception);

    $this->get(route('settings.notifications.index'))->assertOk()->assertDontSee('Registro de envíos');

    Volt::test('pages.settings.notifications.index')
        ->call('selectTab', 'registro')
        ->assertSet('tab', 'avisos')
        ->call('save')
        ->assertForbidden();
});

test('preferencias del paciente desde la ficha: recepción las guarda; sin permiso no entra', function () {
    $reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);
    $this->actingAs($reception);

    Volt::test('notifications.patient-preferences', ['patient' => $this->patient])
        ->assertSee('rosa@example.pe')
        ->set('types.recall_reminder', false)
        ->call('save')
        ->assertSee('Preferencias guardadas.');

    $prefs = app(NotificationSettingsService::class)->preferencesFor($this->patient);
    expect($prefs->email_enabled)->toBeTrue()
        ->and($prefs->allows('recall_reminder'))->toBeFalse()
        ->and($prefs->allows('appointment_reminder'))->toBeTrue();

    $plain = User::factory()->create();
    $this->actingAs($plain);
    Volt::test('notifications.patient-preferences', ['patient' => $this->patient])->assertForbidden();
});

test('el seeder de permisos reparte como la referencia y es idempotente', function () {
    $this->seed(NotificationsPermissionsSeeder::class);

    $dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);

    expect($dentist->can('notifications.preferences.write'))->toBeTrue()
        ->and($dentist->can('notifications.settings.read'))->toBeTrue()
        ->and($dentist->can('notifications.settings.write'))->toBeFalse()
        ->and($dentist->can('notifications.logs.read'))->toBeFalse()
        ->and($assistant->can('notifications.send'))->toBeTrue()
        ->and($this->admin->can('notifications.logs.read'))->toBeTrue();
});

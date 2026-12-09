<?php

use App\Enums\CommunicationStatus;
use App\Enums\NotificationType;
use App\Enums\UserRole;
use App\Models\CommunicationMessage;
use App\Models\Patient;
use App\Models\User;
use App\Services\NotificationSettingsService;
use App\Services\NotificationTriggers;
use Database\Seeders\Permissions\NotificationsPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Collection;
use Livewire\Volt\Volt;

/*
 * Bienvenida al registrar un paciente (DentalPin notifications `on_patient_created`, tipo `welcome`):
 * activa pero manual por defecto; con envío automático sale el correo una sola vez.
 */

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(NotificationsPermissionsSeeder::class);
    $this->admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->actingAs($this->admin);
});

function welcomeRows(): Collection
{
    return CommunicationMessage::query()->where('template_key', NotificationType::Welcome->value)->get();
}

function welcomeMails(): array
{
    return array_values(iterator_to_array(app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()));
}

test('la bienvenida viene activa pero sin envío automático, como la referencia', function () {
    $settings = app(NotificationSettingsService::class)->clinicSettings(1);

    expect($settings['welcome'])->toBe(['enabled' => true, 'auto_send' => false]);

    Patient::factory()->create(['email' => 'nuevo@example.pe']);

    expect(welcomeRows())->toHaveCount(0)
        ->and(welcomeMails())->toHaveCount(0);
});

test('con envío automático, registrar un paciente con correo le envía la bienvenida una sola vez', function () {
    app(NotificationSettingsService::class)->updateClinicSettings(1, ['welcome' => ['auto_send' => true]]);

    $patient = Patient::factory()->create(['first_names' => 'Lucía', 'paternal_surname' => 'Mamani', 'email' => 'lucia@example.pe']);

    $rows = welcomeRows();
    expect($rows)->toHaveCount(1);
    $row = $rows->first();

    expect($row->status)->toBe(CommunicationStatus::Sent)
        ->and($row->patient_id)->toBe($patient->id)
        ->and($row->triggered_by_event)->toBe('patient.created')
        ->and($row->dedup_key)->toBe('welcome:'.$patient->id)
        ->and($row->body_text)->toContain('Gracias por registrarse')
        ->and($row->body_text)->not->toContain('{');

    // Editar el paciente no repite la bienvenida.
    $patient->update(['email' => 'lucia2@example.pe']);
    app(NotificationTriggers::class)->onPatientCreated($patient->fresh());

    expect(welcomeRows())->toHaveCount(1)
        ->and(welcomeMails())->toHaveCount(1);
});

test('sin correo no se registra nada; desactivada o «no contactar» tampoco sale', function () {
    $service = app(NotificationSettingsService::class);
    $service->updateClinicSettings(1, ['welcome' => ['auto_send' => true]]);

    Patient::factory()->create(['email' => null]);
    expect(welcomeRows())->toHaveCount(0);

    Patient::factory()->create(['email' => 'nocontactar@example.pe', 'do_not_contact' => true]);
    expect(welcomeRows()->first()->error_message)->toBe('do_not_contact');

    $service->updateClinicSettings(1, ['welcome' => ['enabled' => false]]);
    Patient::factory()->create(['email' => 'otro@example.pe']);

    expect(welcomeRows())->toHaveCount(1)
        ->and(welcomeMails())->toHaveCount(0);
});

test('pantallas: el tipo aparece en ajustes de la clínica y en las preferencias del paciente', function () {
    $patient = Patient::factory()->create(['email' => 'p@example.pe']);

    Volt::test('pages.settings.notifications.index')->assertSee('Bienvenida');
    Volt::test('notifications.patient-preferences', ['patient' => $patient])->assertSee('Bienvenida');
});

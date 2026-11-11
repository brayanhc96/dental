<?php

use App\Enums\AppointmentStatus;
use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\CalendarFeedToken;
use App\Models\Patient;
use App\Models\ProfessionalSchedule;
use App\Models\User;
use App\Services\AppointmentBookingService;
use App\Services\CheckInQrService;
use App\Support\ClinicClock;
use Carbon\Carbon;
use Database\Seeders\ClinicScheduleSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(ClinicScheduleSeeder::class);
    Carbon::setTestNow(Carbon::parse('2026-10-12 08:00:00', 'America/Lima'));
});

afterEach(function () {
    Carbon::setTestNow();
});

function icsDentist(string $name): User
{
    $dentist = User::factory()->create(['name' => $name]);
    $dentist->assignRole(UserRole::Dentist->value);
    ProfessionalSchedule::query()->create([
        'clinic_id' => 1, 'user_id' => $dentist->id, 'weekday' => 1,
        'start_time' => '09:00:00', 'end_time' => '13:00:00',
    ]);

    return $dentist;
}

function icsBook(User $dentist, string $from = '10:00', string $to = '11:00'): Appointment
{
    test()->actingAs(User::query()->where('email', 'admin@consultorio.test')->firstOrFail());

    return app(AppointmentBookingService::class)->create([
        'patient_id' => Patient::factory()->create()->id,
        'dentist_id' => $dentist->id,
        'starts_at' => ClinicClock::fromLocal('2026-10-12', $from),
        'ends_at' => ClinicClock::fromLocal('2026-10-12', $to),
    ]);
}

test('descarga .ics de una cita en UTC con CRLF', function () {
    $appointment = icsBook(icsDentist('Dra. Ana'));

    $response = $this->get(route('appointments.ics', $appointment->id))->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('text/calendar');
    $body = $response->getContent();
    expect($body)->toContain("BEGIN:VCALENDAR\r\n")
        ->toContain('DTSTART:20261012T150000Z') // 10:00 Lima = 15:00 UTC
        ->toContain('DTEND:20261012T160000Z')
        ->toContain("END:VCALENDAR\r\n");
});

test('el .ics por cita exige login y respeta view_own', function () {
    $ana = icsDentist('Dra. Ana');
    $luis = icsDentist('Dr. Luis');
    $theirs = icsBook($luis);

    auth()->logout();
    $this->get(route('appointments.ics', $theirs->id))->assertRedirect('/login');

    $this->actingAs($ana)->get(route('appointments.ics', $theirs->id))->assertNotFound();
});

test('el feed por token entrega solo las citas del profesional y se puede revocar', function () {
    $ana = icsDentist('Dra. Ana');
    $luis = icsDentist('Dr. Luis');
    $mine = icsBook($ana, '09:00', '10:00');
    icsBook($luis, '10:00', '11:00');

    [$record, $plain] = CalendarFeedToken::issue($ana, $ana);

    expect($record->token_hash)->not->toBe($plain)->and(strlen($plain))->toBe(48);

    auth()->logout();
    $body = $this->get(route('appointments.feed', $plain))->assertOk()->getContent();
    expect(substr_count($body, 'BEGIN:VEVENT'))->toBe(1)
        ->and($body)->toContain('UID:cita-'.$mine->id.'@');
    expect(CalendarFeedToken::query()->withoutGlobalScopes()->find($record->id)->last_used_at)->not->toBeNull();

    $this->actingAs($ana)->delete(route('appointments.feeds.revoke', $record->id))->assertRedirect();

    auth()->logout();
    $this->get(route('appointments.feed', $plain))->assertNotFound();
});

test('un token desconocido responde 404', function () {
    $this->get(route('appointments.feed', str_repeat('a', 48)))->assertNotFound();
});

test('emitir token: odontólogo solo para sí mismo', function () {
    $ana = icsDentist('Dra. Ana');
    $luis = icsDentist('Dr. Luis');

    $this->actingAs($ana)->post(route('appointments.feeds.store'), ['professional_id' => $luis->id])->assertForbidden();

    $this->actingAs($ana)->post(route('appointments.feeds.store'), ['professional_id' => $ana->id])
        ->assertRedirect(route('appointments.feeds'))
        ->assertSessionHas('feed_url');

    expect(CalendarFeedToken::query()->where('professional_id', $ana->id)->count())->toBe(1);
});

test('el QR firmado marca llegada y pasa la cita a En espera', function () {
    $appointment = icsBook(icsDentist('Dra. Ana'));
    $url = app(CheckInQrService::class)->url($appointment);

    $recepcion = User::factory()->create()->assignRole(UserRole::Receptionist->value);

    $this->actingAs($recepcion)->get($url)->assertRedirect(route('waiting-room.panel'));

    $appointment->refresh();
    expect($appointment->status)->toBe(AppointmentStatus::Waiting)->and($appointment->checked_in_at)->not->toBeNull();

    // Segundo escaneo: idempotente.
    $this->actingAs($recepcion)->get($url)->assertRedirect(route('waiting-room.panel'));
    expect($appointment->refresh()->status)->toBe(AppointmentStatus::Waiting);
});

test('el check-in rechaza URL sin firma, expirada o sin permiso', function () {
    $appointment = icsBook(icsDentist('Dra. Ana'));
    $recepcion = User::factory()->create()->assignRole(UserRole::Receptionist->value);

    $this->actingAs($recepcion)->get(route('appointments.checkin', $appointment->id))->assertForbidden();

    $url = app(CheckInQrService::class)->url($appointment);
    $sinPermiso = User::factory()->create();
    $this->actingAs($sinPermiso)->get($url)->assertForbidden();

    Carbon::setTestNow(Carbon::parse('2026-10-13 08:00:00', 'America/Lima'));
    $this->actingAs($recepcion)->get($url)->assertForbidden();
    expect($appointment->refresh()->status)->not->toBe(AppointmentStatus::Waiting);
});

test('la pantalla del QR muestra el enlace firmado', function () {
    $appointment = icsBook(icsDentist('Dra. Ana'));

    $this->get(route('appointments.qr', $appointment->id))
        ->assertOk()
        ->assertSee('signature=', false);
});

test('la agenda colorea por estado cuando se pide', function () {
    $this->actingAs(User::query()->where('email', 'admin@consultorio.test')->firstOrFail());

    Volt::test('pages.appointments.index')
        ->set('colorBy', 'status')
        ->assertSee('Leyenda de estados')
        ->set('colorBy', 'otro')
        ->assertSet('colorBy', 'professional');
});

<?php

use App\Enums\AppointmentStatus;
use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\Clinic;
use App\Models\Patient;
use App\Models\ProfessionalSchedule;
use App\Models\User;
use App\Services\Agenda\AppointmentIcsExporter;
use App\Services\Agenda\CheckinTokens;
use App\Services\Agenda\PublicCheckinService;
use App\Services\AppointmentBookingService;
use App\Support\ClinicClock;
use Carbon\Carbon;
use Database\Seeders\ClinicScheduleSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(ClinicScheduleSeeder::class);
    Carbon::setTestNow(Carbon::parse('2026-10-12 08:00:00', 'America/Lima'));
    RateLimiter::clear('agenda-checkin-ip:127.0.0.1');
});

afterEach(function () {
    Carbon::setTestNow();
});

// --- ICS -----------------------------------------------------------------

test('exporta la cita como .ics válido (RFC 5545)', function () {
    $this->actingAs(icsAdmin());
    $dentist = icsDentist('Dra. Ana');
    $patient = Patient::factory()->create(['first_names' => 'María José', 'paternal_surname' => 'Pérez', 'maternal_surname' => 'Ñahui']);
    $appointment = icsBook($patient, $dentist, '10:00', '10:30');

    $response = $this->get(route('agenda.appointments.ics', $appointment))->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('text/calendar')
        ->and($response->headers->get('Content-Disposition'))->toContain('attachment')->toContain('.ics');

    $body = $response->getContent();
    expect($body)->toStartWith("BEGIN:VCALENDAR\r\n")
        ->toEndWith("END:VCALENDAR\r\n")
        ->toContain("VERSION:2.0\r\n")
        ->toContain("METHOD:PUBLISH\r\n")
        ->toContain("UID:cita-{$appointment->id}@")
        ->toContain("DTSTART:20261012T150000Z\r\n")
        ->toContain("DTEND:20261012T153000Z\r\n")
        ->toContain('SUMMARY:Cita dental')
        ->toContain("STATUS:CONFIRMED\r\n");

    // Desplegado (RFC 5545 §3.1) la descripción lleva paciente y profesional.
    expect(str_replace("\r\n ", '', $body))
        ->toContain('DESCRIPTION:Paciente: Pérez Ñahui\\, María José\\nProfesional: Dra. Ana');

    foreach (explode("\r\n", rtrim($body, "\r\n")) as $line) {
        expect(strlen($line))->toBeLessThanOrEqual(75);
    }
});

test('una cita cancelada sale como CANCELLED', function () {
    $this->actingAs(icsAdmin());
    $appointment = icsBook(Patient::factory()->create(), icsDentist('Dr. Luis'), '10:00', '10:30');
    app(AppointmentBookingService::class)->transition($appointment, AppointmentStatus::Cancelled, 'Paciente avisó');

    $this->get(route('agenda.appointments.ics', $appointment))->assertOk()->assertSee("STATUS:CANCELLED\r\n", false);
});

test('escapa texto y pliega líneas largas sin partir UTF-8', function () {
    $exporter = new AppointmentIcsExporter;

    expect($exporter->escape("a,b;c\\d\ne"))->toBe('a\\,b\\;c\\\\d\\ne');

    $line = 'DESCRIPTION:'.str_repeat('ñ', 80);
    $folded = $exporter->fold($line);
    expect(count($folded))->toBeGreaterThan(1);
    foreach ($folded as $index => $part) {
        expect(strlen($part))->toBeLessThanOrEqual(75)->and(mb_check_encoding($part, 'UTF-8'))->toBeTrue();
        if ($index > 0) {
            expect($part)->toStartWith(' ');
        }
    }
    expect(implode('', array_map(fn ($p, $i) => $i === 0 ? $p : substr($p, 1), $folded, array_keys($folded))))->toBe($line);
});

test('el .ics exige login y que la cita sea visible', function () {
    $this->actingAs(icsAdmin());
    $ana = icsDentist('Dra. Ana');
    $luis = icsDentist('Dr. Luis');
    $theirs = icsBook(Patient::factory()->create(), $luis, '10:00', '10:30');

    auth()->logout();
    $this->get(route('agenda.appointments.ics', $theirs))->assertRedirect('/login');

    $this->actingAs($ana)->get(route('agenda.appointments.ics', $theirs))->assertForbidden();
    $this->actingAs(User::factory()->create())->get(route('agenda.appointments.ics', $theirs))->assertForbidden();
});

test('el .ics no expone citas de otra clínica', function () {
    $this->actingAs(icsAdmin());
    $appointment = icsBook(Patient::factory()->create(), icsDentist('Dra. Ana'), '10:00', '10:30');

    $other = Clinic::query()->create(['trade_name' => 'Otra', 'portal_channels' => '[]']);
    $stranger = User::factory()->create(['clinic_id' => $other->id]);
    $stranger->assignRole(UserRole::Admin->value);

    $this->actingAs($stranger)->get(route('agenda.appointments.ics', $appointment))->assertNotFound();
});

// --- Token y QR -----------------------------------------------------------

test('el token de llegada vence a los 15 minutos y no se puede alterar', function () {
    $this->actingAs(icsAdmin());
    $appointment = icsBook(Patient::factory()->create(), icsDentist('Dra. Ana'), '10:00', '10:30');
    $tokens = app(CheckinTokens::class);

    $minted = $tokens->mint($appointment);
    expect($tokens->verify($minted['token']))->toBe([(int) $appointment->id, (int) $appointment->clinic_id])
        ->and($minted['url'])->toStartWith(rtrim(config('app.url'), '/').'/p/llegada/')
        ->and($minted['url'])->not->toContain('?');

    $signature = explode('.', $minted['token'])[1];
    $forged = rtrim(strtr(base64_encode((string) json_encode(['t' => 'checkin', 'a' => 999, 'c' => 1, 'e' => now()->addHour()->timestamp])), '+/', '-_'), '=');
    expect($tokens->verify($forged.'.'.$signature))->toBeNull()
        ->and($tokens->verify('basura'))->toBeNull();

    $this->travel(16)->minutes();
    expect($tokens->verify($minted['token']))->toBeNull();
});

test('el QR en SVG solo lo genera quien gestiona la cita', function () {
    $this->actingAs(icsAdmin());
    $ana = icsDentist('Dra. Ana');
    $appointment = icsBook(Patient::factory()->create(), $ana, '10:00', '10:30');

    $this->get(route('agenda.appointments.checkin-qr', $appointment))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/svg+xml')
        ->assertSee('<svg', false);

    $this->actingAs(icsDentist('Dr. Luis'))->get(route('agenda.appointments.checkin-qr', $appointment))->assertForbidden();
});

test('recepción ve el QR de llegada en la cita programada', function () {
    $this->actingAs(icsAdmin());
    $appointment = icsBook(Patient::factory()->create(), icsDentist('Dra. Ana'), '10:00', '10:30');

    $this->actingAs(User::factory()->create()->assignRole(UserRole::Receptionist->value));

    Volt::test('pages.appointments.index')
        ->call('openAppointment', $appointment->id)
        ->assertSee('Añadir al calendario (.ics)')
        ->assertSee('QR de llegada');

    Volt::test('agenda.checkin-qr', ['appointmentId' => $appointment->id])
        ->call('generate')
        ->assertSet('open', true)
        ->assertSee('<svg', false)
        ->assertSee('Vence a las');
});

// --- Canje público -----------------------------------------------------------

test('el paciente registra su llegada escaneando el QR sin login', function () {
    $this->actingAs(icsAdmin());
    $appointment = icsBook(Patient::factory()->create(), icsDentist('Dra. Ana'), '10:00', '10:30');
    $token = app(CheckinTokens::class)->mint($appointment)['token'];
    auth()->logout();

    $this->get(route('agenda.checkin.public', ['token' => $token]))->assertOk()->assertSee('Registro de llegada');
    // El GET no cambia nada.
    expect(Appointment::query()->withoutGlobalScopes()->find($appointment->id)->status)->toBe(AppointmentStatus::Scheduled);

    Volt::test('pages.agenda.checkin', ['token' => $token])
        ->call('redeem')
        ->assertSet('state', 'done')
        ->assertSee('Llegada registrada');

    $fresh = Appointment::query()->withoutGlobalScopes()->find($appointment->id);
    expect($fresh->status)->toBe(AppointmentStatus::Waiting)
        ->and($fresh->checked_in_at)->not->toBeNull()
        ->and(AuditLog::query()->withoutGlobalScopes()->where('action', 'appointments.checked_in_qr')->where('auditable_id', $appointment->id)->exists())->toBeTrue();

    // Volver a escanear es idempotente.
    expect(app(PublicCheckinService::class)->redeem($token, '10.0.0.2'))->toBe(PublicCheckinService::ALREADY);
});

test('una cita confirmada también pasa a En espera', function () {
    $this->actingAs(icsAdmin());
    $appointment = icsBook(Patient::factory()->create(), icsDentist('Dra. Ana'), '10:00', '10:30');
    app(AppointmentBookingService::class)->transition($appointment, AppointmentStatus::Confirmed);
    $token = app(CheckinTokens::class)->mint($appointment)['token'];
    auth()->logout();

    expect(app(PublicCheckinService::class)->redeem($token, '10.0.0.3'))->toBe(PublicCheckinService::DONE)
        ->and(Appointment::query()->withoutGlobalScopes()->find($appointment->id)->status)->toBe(AppointmentStatus::Waiting);
});

test('rechaza códigos vencidos, alterados o de citas en otro estado', function () {
    $this->actingAs(icsAdmin());
    $appointment = icsBook(Patient::factory()->create(), icsDentist('Dra. Ana'), '10:00', '10:30');
    $token = app(CheckinTokens::class)->mint($appointment)['token'];
    app(AppointmentBookingService::class)->transition($appointment, AppointmentStatus::Cancelled, 'No vendrá');
    auth()->logout();

    $service = app(PublicCheckinService::class);
    expect($service->redeem($token, '10.0.0.4'))->toBe(PublicCheckinService::WRONG_STATE)
        ->and($service->redeem($token.'x', '10.0.0.4'))->toBe(PublicCheckinService::INVALID);

    $this->actingAs(icsAdmin());
    $other = icsBook(Patient::factory()->create(), icsDentist('Dr. Luis'), '11:00', '11:30');
    $late = app(CheckinTokens::class)->mint($other)['token'];
    auth()->logout();
    $this->travel(16)->minutes();

    Volt::test('pages.agenda.checkin', ['token' => $late])
        ->call('redeem')
        ->assertSet('state', 'invalid')
        ->assertSee('no es válido o ya venció');
    expect(Appointment::query()->withoutGlobalScopes()->find($other->id)->status)->toBe(AppointmentStatus::Scheduled);
});

test('limita los intentos por código', function () {
    $service = app(PublicCheckinService::class);

    foreach (range(1, 5) as $i) {
        expect($service->redeem('aaa.bbb', '10.0.1.'.$i))->toBe(PublicCheckinService::INVALID);
    }
    expect($service->redeem('aaa.bbb', '10.0.1.9'))->toBe(PublicCheckinService::THROTTLED);
});

function icsAdmin(): User
{
    return User::query()->where('email', 'admin@consultorio.test')->firstOrFail();
}

function icsDentist(string $name): User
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

function icsBook(Patient $patient, User $dentist, string $from, string $to): Appointment
{
    return app(AppointmentBookingService::class)->create([
        'patient_id' => $patient->id,
        'dentist_id' => $dentist->id,
        'starts_at' => ClinicClock::fromLocal('2026-10-12', $from),
        'ends_at' => ClinicClock::fromLocal('2026-10-12', $to),
    ]);
}

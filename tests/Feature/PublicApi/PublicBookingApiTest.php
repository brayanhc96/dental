<?php

use App\Enums\AppointmentStatus;
use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\OnlineBookingRequest;
use App\Models\Patient;
use App\Models\ProfessionalSchedule;
use App\Models\Service;
use App\Models\User;
use App\Support\ClinicClock;
use App\Support\PublicId;
use Carbon\CarbonImmutable;
use Database\Seeders\ClinicScheduleSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\ServiceCatalogSeeder;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

const ORIGIN = 'https://www.consultorio.test';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(ServiceCatalogSeeder::class);
    $this->seed(ClinicScheduleSeeder::class);

    config([
        'public_api.allowed_origins' => [ORIGIN],
        'public_api.whatsapp_number' => '51999999999',
        'public_api.online_min_lead_minutes' => 120,
    ]);

    $this->service = Service::query()->where('code', 'DX-EVA')->firstOrFail(); // 30 min, reservable en línea
    $this->dentist = User::factory()->create([
        'name' => 'Dra. Ana Torres',
        'is_bookable_online' => true,
    ])->assignRole(UserRole::Dentist->value);

    foreach (range(1, 6) as $weekday) {
        ProfessionalSchedule::query()->create([
            'clinic_id' => 1,
            'user_id' => $this->dentist->id,
            'weekday' => $weekday,
            'start_time' => '09:00:00',
            'end_time' => '13:00:00',
        ]);
    }

    $this->serviceId = PublicId::encode('svc', (int) $this->service->id);
    $this->dentistId = PublicId::encode('den', (int) $this->dentist->id);
    $this->day = nextWeekdayAtLeast(7, 1); // lunes, al menos dentro de 7 días
    $this->start = $this->day->setTime(10, 0)->toIso8601String();
});

/** Próximo día Lima laborable (lunes) a partir de N días. */
function nextWeekdayAtLeast(int $days, int $isoWeekday): CarbonImmutable
{
    $day = ClinicClock::today()->addDays($days);
    while ($day->dayOfWeekIso !== $isoWeekday) {
        $day = $day->addDay();
    }

    return $day;
}

function bookingBody(string $serviceId, string $dentistId, string $start, array $overrides = []): array
{
    return array_replace_recursive([
        'service_id' => $serviceId,
        'dentist_id' => $dentistId,
        'start' => $start,
        'patient' => [
            'document_type' => 'dni',
            'document_number' => '45678912',
            'first_names' => 'Lucía',
            'last_names' => 'Quispe Rojas',
            'phone' => '987654321',
            'email' => 'lucia@example.com',
            'birth_date' => '1990-05-14',
        ],
        'comment' => 'Me duele una muela',
        'consent' => true,
        'captcha_token' => 'test-ok',
        'website' => '',
    ], $overrides);
}

function postBooking(object $test, array $body, ?string $key = null, array $headers = []): TestResponse
{
    return $test->withHeaders(array_merge(['Origin' => ORIGIN, 'Idempotency-Key' => $key ?? (string) Str::uuid()], $headers))
        ->postJson('/api/public/v1/bookings', $body);
}

test('la disponibilidad trae horas con offset de Lima y no ofrece horas pasadas', function () {
    $response = $this->getJson('/api/public/v1/availability?'.http_build_query([
        'service_id' => $this->serviceId,
        'from' => $this->day->format('Y-m-d'),
    ]));

    $response->assertOk()
        ->assertJsonPath('timezone', 'America/Lima')
        ->assertJsonPath('slot_minutes', 15);

    $slots = collect($response->json('data.0.slots'));
    expect($slots)->not->toBeEmpty()
        ->and($slots->first()['start'])->toEndWith('-05:00');
});

test('una reserva válida crea una cita requested que bloquea el horario', function () {
    $response = postBooking($this, bookingBody($this->serviceId, $this->dentistId, $this->start));

    $response->assertCreated()
        ->assertJsonPath('data.status', 'received')
        ->assertJsonStructure(['data' => ['code', 'manage_token', 'whatsapp_url', 'start', 'end']]);

    $appointment = Appointment::query()->firstOrFail();
    expect($appointment->status)->toBe(AppointmentStatus::Requested)
        ->and($appointment->source->value)->toBe('online');

    $again = $this->getJson('/api/public/v1/availability?'.http_build_query([
        'service_id' => $this->serviceId,
        'dentist_id' => $this->dentistId,
        'from' => $this->day->format('Y-m-d'),
    ]));
    expect(collect($again->json('data.0.slots'))->pluck('start'))->not->toContain($this->start);
});

test('misma clave y mismo cuerpo devuelven la misma respuesta sin duplicar la cita', function () {
    $key = (string) Str::uuid();
    $body = bookingBody($this->serviceId, $this->dentistId, $this->start);

    $first = postBooking($this, $body, $key)->assertCreated();
    $second = postBooking($this, $body, $key)->assertCreated();

    expect($second->json('data.code'))->toBe($first->json('data.code'))
        ->and(Appointment::query()->count())->toBe(1);
});

test('misma clave con otro cuerpo responde 422', function () {
    $key = (string) Str::uuid();
    postBooking($this, bookingBody($this->serviceId, $this->dentistId, $this->start), $key)->assertCreated();

    postBooking($this, bookingBody($this->serviceId, $this->dentistId, $this->start, ['comment' => 'Otro']), $key)
        ->assertStatus(422)
        ->assertJsonPath('code', 'idempotency_key_reused');
});

test('dos reservas al mismo horario: la segunda recibe 409 con alternativas', function () {
    postBooking($this, bookingBody($this->serviceId, $this->dentistId, $this->start))->assertCreated();

    $second = postBooking($this, bookingBody($this->serviceId, $this->dentistId, $this->start, [
        'patient' => ['document_number' => '11223344'],
    ]));

    $second->assertStatus(409)
        ->assertJsonPath('code', 'slot_unavailable')
        ->assertJsonCount(3, 'alternatives');
});

test('honeypot lleno responde 422 genérico', function () {
    postBooking($this, bookingBody($this->serviceId, $this->dentistId, $this->start, ['website' => 'spam']))
        ->assertStatus(422)
        ->assertJsonPath('message', 'Revisa los datos enviados.');
});

test('sin consentimiento responde 422 con el mensaje de privacidad', function () {
    postBooking($this, bookingBody($this->serviceId, $this->dentistId, $this->start, ['consent' => false]))
        ->assertStatus(422)
        ->assertJsonPath('errors.consent.0', 'Debes aceptar la política de privacidad para reservar.');
});

test('origen no permitido responde 403 y no envía cabeceras CORS', function () {
    $response = $this->withHeaders([
        'Origin' => 'https://malo.example',
        'Idempotency-Key' => (string) Str::uuid(),
    ])->postJson('/api/public/v1/bookings', bookingBody($this->serviceId, $this->dentistId, $this->start));

    $response->assertStatus(403)->assertJsonPath('code', 'origin_not_allowed');
    expect($response->headers->get('Access-Control-Allow-Origin'))->toBeNull();
});

test('falta Idempotency-Key responde 400', function () {
    $this->withHeaders(['Origin' => ORIGIN])
        ->postJson('/api/public/v1/bookings', bookingBody($this->serviceId, $this->dentistId, $this->start))
        ->assertStatus(400)
        ->assertJsonPath('code', 'idempotency_key_missing');
});

test('captcha inválido responde 403', function () {
    postBooking($this, bookingBody($this->serviceId, $this->dentistId, $this->start, ['captcha_token' => 'malo']))
        ->assertStatus(403)
        ->assertJsonPath('code', 'captcha_failed');
});

test('el enlace de gestión exige el token correcto y no expone datos del paciente', function () {
    $created = postBooking($this, bookingBody($this->serviceId, $this->dentistId, $this->start))->assertCreated();
    $code = $created->json('data.code');
    $token = $created->json('data.manage_token');

    $this->withHeaders(['X-Booking-Token' => 'token-malo'])->getJson("/api/public/v1/bookings/{$code}")
        ->assertNotFound()
        ->assertJsonPath('code', 'not_found');

    $ok = $this->withHeaders(['X-Booking-Token' => $token])->getJson("/api/public/v1/bookings/{$code}");
    $ok->assertOk()->assertJsonPath('data.status', 'received');

    $body = $ok->getContent();
    expect($body)->not->toContain('45678912')
        ->and($body)->not->toContain('Lucía')
        ->and($body)->not->toContain('lucia@example.com');
});

test('cancelar con menos de 12 horas responde 409', function () {
    $patient = Patient::factory()->create();
    $appointment = (new Appointment)->forceFill([
        'clinic_id' => 1,
        'public_code' => 'ABCD1234',
        'patient_id' => $patient->id,
        'dentist_id' => $this->dentist->id,
        'starts_at' => now()->addHours(5),
        'ends_at' => now()->addHours(5)->addMinutes(30),
        'status' => AppointmentStatus::Requested,
        'source' => 'online',
    ]);
    $appointment->save();

    $token = Str::random(40);
    OnlineBookingRequest::query()->create([
        'clinic_id' => 1,
        'appointment_id' => $appointment->id,
        'patient_id' => $patient->id,
        'code' => 'CANCEL01',
        'manage_token_hash' => hash('sha256', $token),
        'status' => 'received',
    ]);

    $this->withHeaders(['X-Booking-Token' => $token, 'Origin' => ORIGIN])
        ->postJson('/api/public/v1/bookings/CANCEL01/cancel')
        ->assertStatus(409)
        ->assertJsonPath('code', 'cancel_window_closed');
});

test('un documento existente reutiliza el paciente', function () {
    $existing = Patient::factory()->create(['document_type' => 'dni', 'document_number' => '45678912']);

    postBooking($this, bookingBody($this->serviceId, $this->dentistId, $this->start))->assertCreated();

    expect(Patient::query()->where('document_number', '45678912')->count())->toBe(1)
        ->and(Appointment::query()->firstOrFail()->patient_id)->toBe($existing->id);
});

test('un documento nuevo crea un paciente prospecto', function () {
    postBooking($this, bookingBody($this->serviceId, $this->dentistId, $this->start))->assertCreated();

    expect(Patient::query()->where('document_number', '45678912')->firstOrFail()->status->value)->toBe('prospect');
});

test('superar el límite por IP responde 429 con Retry-After', function () {
    $key = (string) Str::uuid();
    foreach (range(1, 5) as $i) {
        postBooking($this, bookingBody($this->serviceId, $this->dentistId, $this->start, ['consent' => false]), $key);
    }

    postBooking($this, bookingBody($this->serviceId, $this->dentistId, $this->start), $key)
        ->assertStatus(429)
        ->assertHeader('Retry-After');
});

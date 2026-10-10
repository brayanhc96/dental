<?php

use App\Enums\AppointmentStatus;
use App\Enums\ScheduleExceptionType;
use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\ProfessionalSchedule;
use App\Models\Room;
use App\Models\ScheduleException;
use App\Models\User;
use App\Services\AppointmentBookingService;
use App\Support\ClinicClock;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\ClinicScheduleSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(ClinicScheduleSeeder::class);
    Carbon::setTestNow(Carbon::parse('2026-10-12 08:00:00', 'America/Lima'));
});

afterEach(function () {
    Carbon::setTestNow();
});

test('solape de profesional bloquea y el borde siguiente si cabe', function () {
    $admin = User::query()->where('email', 'admin@consultorio.test')->first();
    $this->actingAs($admin);
    $dentist = dentistWithHours('Dr. Ana');
    $patient = Patient::factory()->create();
    $other = Patient::factory()->create();
    $book = app(AppointmentBookingService::class);

    $book->create(slot($patient, $dentist, '10:00', '11:00'));

    expect(fn () => $book->create(slot($other, $dentist, '10:30', '11:30')))
        ->toThrow(ValidationException::class);

    expect(Appointment::query()->count())->toBe(1);

    $book->create(slot($other, $dentist, '11:00', '12:00'));
    expect(Appointment::query()->count())->toBe(2);
});

test('solape de sillon y de paciente usan su campo', function () {
    $admin = User::query()->where('email', 'admin@consultorio.test')->first();
    $this->actingAs($admin);
    $ana = dentistWithHours('Dra. Ana');
    $luis = dentistWithHours('Dr. Luis');
    $roomA = Room::query()->orderBy('id')->first();
    $roomB = Room::query()->orderByDesc('id')->first();
    $patient = Patient::factory()->create(['first_names' => 'Rosa', 'paternal_surname' => 'Díaz']);
    $other = Patient::factory()->create();
    $book = app(AppointmentBookingService::class);

    $book->create(slot($patient, $ana, '10:00', '11:00', $roomA->id));

    try {
        $book->create(slot($other, $luis, '10:30', '11:30', $roomA->id));
        expect(false)->toBeTrue();
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('room_id');
    }

    try {
        $book->create(slot($patient, $luis, '10:30', '11:30', $roomB->id));
        expect(false)->toBeTrue();
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('patient_id')
            ->and($exception->errors()['patient_id'][0])->toContain('Rosa');
    }
});

test('cancelada no bloquea y reprogramar 15 minutos sobre si misma si cabe', function () {
    $admin = User::query()->where('email', 'admin@consultorio.test')->first();
    $this->actingAs($admin);
    $dentist = dentistWithHours('Dr. Ana');
    $patient = Patient::factory()->create();
    $book = app(AppointmentBookingService::class);

    $appointment = $book->create(slot($patient, $dentist, '10:00', '11:00'));
    $book->transition($appointment, AppointmentStatus::Cancelled, 'Paciente avisó');

    $again = $book->create(slot(Patient::factory()->create(), $dentist, '10:00', '11:00'));
    expect($again->id)->not->toBe($appointment->id);

    $moved = $book->reschedule(
        $again,
        ClinicClock::fromLocal('2026-10-12', '10:15'),
        ClinicClock::fromLocal('2026-10-12', '11:15'),
    );

    expect(ClinicClock::toLocal($moved->starts_at)->format('H:i'))->toBe('10:15');
});

test('fuera de horario y feriado rechazan la cita', function () {
    $admin = User::query()->where('email', 'admin@consultorio.test')->first();
    $this->actingAs($admin);
    $dentist = dentistWithHours('Dr. Ana');
    $patient = Patient::factory()->create();
    $book = app(AppointmentBookingService::class);

    try {
        $book->create(slot($patient, $dentist, '08:00', '09:00'));
        expect(false)->toBeTrue();
    } catch (ValidationException $exception) {
        expect($exception->errors()['start_time'][0])->toContain('no atiende el lunes');
    }

    ScheduleException::query()->create([
        'clinic_id' => 1,
        'user_id' => null,
        'type' => ScheduleExceptionType::Holiday,
        'starts_at' => ClinicClock::fromLocal('2026-10-12', '00:00'),
        'ends_at' => ClinicClock::fromLocal('2026-10-13', '00:00'),
        'reason' => 'Día de prueba',
        'created_by' => $admin->id,
    ]);

    try {
        $book->create(slot($patient, $dentist, '10:00', '11:00'));
        expect(false)->toBeTrue();
    } catch (ValidationException $exception) {
        expect($exception->errors()['start_time'][0])->toBe('Ese día es feriado: Día de prueba.');
    }
});

test('12 de octubre 10:00 Lima se guarda en UTC y se muestra 10:00', function () {
    $admin = User::query()->where('email', 'admin@consultorio.test')->first();
    $this->actingAs($admin);
    $dentist = dentistWithHours('Dr. Ana');
    $appointment = app(AppointmentBookingService::class)->create(slot(Patient::factory()->create(), $dentist, '10:00', '11:00'));

    expect($appointment->starts_at->timezone('UTC')->format('H:i:s'))->toBe('15:00:00')
        ->and(ClinicClock::toLocal($appointment->starts_at)->format('H:i'))->toBe('10:00');
});

test('isLate, transicion invalida y cancelar sin motivo', function () {
    $admin = User::query()->where('email', 'admin@consultorio.test')->first();
    $this->actingAs($admin);
    $dentist = dentistWithHours('Dr. Ana');
    $book = app(AppointmentBookingService::class);
    $appointment = $book->create(slot(Patient::factory()->create(), $dentist, '10:00', '11:00'));

    Carbon::setTestNow(Carbon::parse('2026-10-12 09:00:00', 'America/Lima'));
    $confirmed = $book->transition($appointment, AppointmentStatus::Confirmed);
    expect($confirmed->isLate())->toBeFalse();

    Carbon::setTestNow(Carbon::parse('2026-10-12 10:20:00', 'America/Lima'));
    expect($confirmed->refresh()->isLate())->toBeTrue();

    $done = $book->transition($confirmed, AppointmentStatus::Waiting);
    $done = $book->transition($done, AppointmentStatus::InChair);
    $done = $book->transition($done, AppointmentStatus::Completed);
    expect($done->patient->refresh()->last_visit_on->toDateString())->toBe('2026-10-12');

    expect(fn () => $book->transition($done, AppointmentStatus::Scheduled))
        ->toThrow(ValidationException::class);

    $fresh = $book->create(slot(Patient::factory()->create(), $dentist, '11:00', '12:00'));
    expect(fn () => $book->transition($fresh, AppointmentStatus::Cancelled, 'no'))
        ->toThrow(ValidationException::class);
});

test('visibilidad y agenda propia', function () {
    $admin = User::query()->where('email', 'admin@consultorio.test')->first();
    $this->actingAs($admin);
    $ana = dentistWithHours('Dra. Ana');
    $luis = dentistWithHours('Dr. Luis');
    $ana->assignRole(UserRole::Dentist->value);
    $luis->assignRole(UserRole::Dentist->value);
    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);

    $book = app(AppointmentBookingService::class);
    $ofLuis = $book->create(slot(Patient::factory()->create(['first_names' => 'Secreto', 'paternal_surname' => 'Oculto']), $luis, '10:00', '11:00'));

    $this->actingAs($ana);
    expect(Appointment::query()->visibleTo($ana)->whereKey($ofLuis->id)->exists())->toBeFalse()
        ->and($ana->can('view', $ofLuis))->toBeFalse();

    expect(fn () => $book->create(slot(Patient::factory()->create(), $luis, '11:00', '12:00')))
        ->toThrow(function (ValidationException $exception) {
            expect($exception->errors())->toHaveKey('dentist_id');
        });

    $this->actingAs($assistant);
    expect(Appointment::query()->visibleTo($assistant)->whereKey($ofLuis->id)->exists())->toBeTrue();

    $plain = dentistWithHours('Dra. Nidia');
    $this->actingAs($admin);
    $book->create(slot(Patient::factory()->create(['first_names' => 'Secreto', 'paternal_surname' => 'Nadie']), $plain, '10:00', '11:00'));

    $this->actingAs($plain);
    expect(fn () => $book->create(slot(Patient::factory()->create(), $plain, '10:30', '11:30')))
        ->toThrow(function (ValidationException $exception) {
            expect($exception->errors()['start_time'][0])->toBe('El horario se cruza con otra cita del profesional. Elige otro horario.');
        });
});

function dentistWithHours(string $name): User
{
    $dentist = User::factory()->create(['name' => $name]);

    ProfessionalSchedule::query()->create([
        'clinic_id' => 1,
        'user_id' => $dentist->id,
        'weekday' => 1,
        'start_time' => '09:00:00',
        'end_time' => '13:00:00',
    ]);

    return $dentist;
}

/**
 * @return array{patient_id: int, dentist_id: int, room_id: int|null, starts_at: CarbonImmutable, ends_at: CarbonImmutable}
 */
function slot(Patient $patient, User $dentist, string $from, string $to, ?int $roomId = null): array
{
    return [
        'patient_id' => $patient->id,
        'dentist_id' => $dentist->id,
        'room_id' => $roomId,
        'starts_at' => ClinicClock::fromLocal('2026-10-12', $from),
        'ends_at' => ClinicClock::fromLocal('2026-10-12', $to),
    ];
}

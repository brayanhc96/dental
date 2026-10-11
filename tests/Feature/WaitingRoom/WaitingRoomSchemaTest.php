<?php

use App\Models\DisplayScreen;
use App\Models\Patient;
use App\Models\ProfessionalSchedule;
use App\Models\QueueCall;
use App\Models\Room;
use App\Models\User;
use App\Services\AppointmentBookingService;
use App\Services\WaitingRoomService;
use App\Support\ClinicClock;
use Carbon\Carbon;
use Database\Seeders\ClinicScheduleSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\UniqueConstraintViolationException;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(ClinicScheduleSeeder::class);
    Carbon::setTestNow(Carbon::parse('2026-10-12 09:00:00', 'America/Lima'));
});

afterEach(function () {
    Carbon::setTestNow();
});

test('room short_code is unique per clinic', function () {
    expect(fn () => Room::query()->create([
        'clinic_id' => 1,
        'name' => 'Extra',
        'short_code' => 'C-1',
        'color' => '#000000',
        'is_active' => true,
        'sort_order' => 9,
    ]))->toThrow(UniqueConstraintViolationException::class);
});

test('display screen token validation uses hash_equals', function () {
    $created = DisplayScreen::createWithToken([
        'clinic_id' => 1,
        'code' => 'recepcion',
        'name' => 'Recepción principal',
    ]);

    $screen = $created['screen'];
    $plain = $created['plain_token'];

    expect($screen->tokenMatches($plain))->toBeTrue()
        ->and($screen->tokenMatches('wrong-token'))->toBeFalse();
});

test('record call creates queue_calls ordered by called_at', function () {
    $admin = User::query()->where('email', 'admin@consultorio.test')->first();
    $this->actingAs($admin);

    $room = Room::query()->where('short_code', 'C-1')->first();
    $dentist = User::factory()->create(['name' => 'Dra. Ana']);
    $weekday = Carbon::parse('2026-10-12', 'America/Lima')->dayOfWeekIso;
    ProfessionalSchedule::query()->create([
        'clinic_id' => 1,
        'user_id' => $dentist->id,
        'weekday' => $weekday,
        'start_time' => '09:00:00',
        'end_time' => '19:00:00',
    ]);
    $patient = Patient::factory()->create();
    $book = app(AppointmentBookingService::class);
    $waiting = app(WaitingRoomService::class);

    $appointment = $book->create([
        'patient_id' => $patient->id,
        'dentist_id' => $dentist->id,
        'room_id' => $room->id,
        'starts_at' => ClinicClock::fromLocal('2026-10-12', '10:00'),
        'ends_at' => ClinicClock::fromLocal('2026-10-12', '11:00'),
    ]);

    $first = $waiting->recordCall($appointment);
    Carbon::setTestNow(Carbon::parse('2026-10-12 09:05:00', 'America/Lima'));
    $second = $waiting->recordCall($appointment, isRecall: true);

    $latest = QueueCall::query()->orderByDesc('called_at')->first();

    expect($latest?->id)->toBe($second->id)
        ->and($first->is_recall)->toBeFalse()
        ->and($second->is_recall)->toBeTrue();
});

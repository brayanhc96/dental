<?php

use App\Models\DisplayScreen;
use App\Models\Patient;
use App\Models\ProfessionalSchedule;
use App\Models\Room;
use App\Models\User;
use App\Services\AppointmentBookingService;
use App\Services\WaitingRoomService;
use App\Support\ClinicClock;
use Carbon\Carbon;
use Database\Seeders\ClinicScheduleSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(ClinicScheduleSeeder::class);
    Carbon::setTestNow(Carbon::parse('2026-10-12 09:00:00', 'America/Lima'));
});

afterEach(function () {
    Carbon::setTestNow();
});

test('tv screen requires valid token', function () {
    $created = DisplayScreen::createWithToken([
        'clinic_id' => 1,
        'code' => 'test-screen',
        'name' => 'Test',
    ]);
    $created['screen']->rooms()->sync(Room::query()->pluck('id'));

    $this->get(route('display.screen', ['code' => 'test-screen']))
        ->assertForbidden();

    $this->get(route('display.screen', ['code' => 'test-screen', 'token' => 'bad']))
        ->assertForbidden();
});

test('tv screen shows privacy formatted name only', function () {
    $created = DisplayScreen::createWithToken([
        'clinic_id' => 1,
        'code' => 'priv-screen-2',
        'name' => 'Privacidad',
    ]);
    $screen = $created['screen'];
    $token = $created['plain_token'];
    $room = Room::query()->first();
    $screen->rooms()->sync([$room->id]);

    $patient = Patient::factory()->create([
        'first_names' => 'María Fernanda',
        'paternal_surname' => 'Pérez',
        'document_number' => '12345678',
    ]);

    $dentist = User::query()->where('email', 'admin@consultorio.test')->first();
    $weekday = Carbon::parse('2026-10-12', 'America/Lima')->dayOfWeekIso;
    ProfessionalSchedule::query()->create([
        'clinic_id' => 1,
        'user_id' => $dentist->id,
        'weekday' => $weekday,
        'start_time' => '09:00:00',
        'end_time' => '19:00:00',
    ]);

    $appointment = app(AppointmentBookingService::class)->create([
        'patient_id' => $patient->id,
        'dentist_id' => $dentist->id,
        'room_id' => $room->id,
        'starts_at' => ClinicClock::fromLocal('2026-10-12', '10:00'),
        'ends_at' => ClinicClock::fromLocal('2026-10-12', '11:00'),
    ]);

    app(WaitingRoomService::class)->recordCall($appointment, $screen);

    $this->get(route('display.screen', ['code' => 'priv-screen-2', 'token' => $token]))
        ->assertOk()
        ->assertSee('M. PÉRE.')
        ->assertDontSee('María Fernanda')
        ->assertDontSee('Pérez')
        ->assertDontSee('12345678');
});

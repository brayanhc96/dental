<?php

use App\Models\Patient;
use App\Models\ProfessionalSchedule;
use App\Models\QueueCall;
use App\Models\Room;
use App\Models\User;
use App\Services\AppointmentBookingService;
use App\Support\ClinicClock;
use Carbon\Carbon;
use Database\Seeders\ClinicScheduleSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(ClinicScheduleSeeder::class);
    Carbon::setTestNow(Carbon::parse('2026-10-12 09:00:00', 'America/Lima'));
});

afterEach(function () {
    Carbon::setTestNow();
});

test('receptionist can open waiting room panel', function () {
    $user = User::query()->where('email', 'admin@consultorio.test')->first();

    $this->actingAs($user)
        ->get(route('waiting-room.panel'))
        ->assertOk()
        ->assertSee('Sala de espera');
});

test('user without appointments manage gets forbidden on panel', function () {
    $user = User::factory()->create();
    $user->syncRoles([]);

    $this->actingAs($user)
        ->get(route('waiting-room.panel'))
        ->assertForbidden();
});

test('call next records queue call via livewire', function () {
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
    app(AppointmentBookingService::class)->create([
        'patient_id' => $patient->id,
        'dentist_id' => $dentist->id,
        'room_id' => $room->id,
        'starts_at' => ClinicClock::fromLocal('2026-10-12', '10:00'),
        'ends_at' => ClinicClock::fromLocal('2026-10-12', '11:00'),
    ]);

    Volt::test('pages.waiting-room.panel')
        ->set('roomId', $room->id)
        ->call('callNext')
        ->assertHasNoErrors();

    expect(QueueCall::query()->count())->toBe(1);
});

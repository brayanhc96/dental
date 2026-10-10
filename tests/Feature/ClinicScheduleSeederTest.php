<?php

use App\Enums\ScheduleExceptionType;
use App\Models\ClinicHour;
use App\Models\ProfessionalSchedule;
use App\Models\Room;
use App\Models\ScheduleException;
use App\Models\User;
use App\Services\ClinicHoursGuard;
use Carbon\Carbon;
use Database\Seeders\ClinicScheduleSeeder;
use Database\Seeders\HolidaysSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('horarios del consultorio y dos sillones', function () {
    $this->seed(ClinicScheduleSeeder::class);

    expect(Room::query()->count())->toBe(2)
        ->and(ClinicHour::query()->where('weekday', 1)->count())->toBe(2)
        ->and(ClinicHour::query()->where('weekday', 6)->count())->toBe(1)
        ->and(ClinicHour::query()->where('weekday', 7)->count())->toBe(0);
});

test('turnos del mismo dia no deben solaparse', function () {
    $this->seed(ClinicScheduleSeeder::class);
    $guard = new ClinicHoursGuard;

    expect($guard->overlaps(1, 1, '10:00:00', '12:00:00'))->toBeTrue()
        ->and($guard->overlaps(1, 1, '13:00:00', '15:00:00'))->toBeFalse()
        ->and($guard->contains(1, 1, '09:30:00', '12:00:00'))->toBeTrue()
        ->and($guard->contains(1, 1, '08:00:00', '10:00:00'))->toBeFalse();
});

test('horario profesional fuera del consultorio se detecta', function () {
    $this->seed(ClinicScheduleSeeder::class);
    $guard = new ClinicHoursGuard;
    $dentist = User::factory()->create();
    $room = Room::query()->first();

    expect($guard->contains(1, 1, '09:00:00', '13:00:00'))->toBeTrue();

    ProfessionalSchedule::query()->create([
        'clinic_id' => 1,
        'user_id' => $dentist->id,
        'weekday' => 1,
        'start_time' => '09:00:00',
        'end_time' => '13:00:00',
        'room_id' => $room->id,
    ]);

    expect($guard->contains(1, 1, '14:00:00', '20:00:00'))->toBeFalse();
});

test('feriado 28 julio 2026 cubre el dia completo en Lima como UTC', function () {
    $this->seed(HolidaysSeeder::class);

    $holiday = ScheduleException::query()
        ->where('type', ScheduleExceptionType::Holiday)
        ->where('starts_at', Carbon::parse('2026-07-28 00:00:00', 'America/Lima')->utc())
        ->first();

    expect($holiday)->not->toBeNull()
        ->and($holiday->starts_at->equalTo(Carbon::parse('2026-07-28 05:00:00', 'UTC')))->toBeTrue()
        ->and($holiday->ends_at->equalTo(Carbon::parse('2026-07-29 05:00:00', 'UTC')))->toBeTrue()
        ->and($holiday->user_id)->toBeNull()
        ->and($holiday->reason)->toBe('Fiestas Patrias');
});

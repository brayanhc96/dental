?<?php

use App\Enums\ScheduleExceptionType;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Clinic;
use App\Models\ClinicHour;
use App\Models\ProfessionalSchedule;
use App\Models\Room;
use App\Models\ScheduleException;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('el administrador agrega un turno y no puede cruzar otro del mismo día', function () {
    $admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->actingAs($admin);

    Volt::test('pages.settings.schedule.index')
        ->set('turn_weekday', 2)
        ->set('turn_start', '09:00')
        ->set('turn_end', '13:00')
        ->call('addTurn')
        ->assertHasNoErrors();

    expect(ClinicHour::query()->where('weekday', 2)->count())->toBe(1);

    Volt::test('pages.settings.schedule.index')
        ->set('turn_weekday', 2)
        ->set('turn_start', '12:00')
        ->set('turn_end', '14:00')
        ->call('addTurn')
        ->assertHasErrors(['turn_start']);

    expect(ClinicHour::query()->where('weekday', 2)->count())->toBe(1);
});

test('un feriado de día completo se guarda desde las 00:00 hasta la medianoche de Lima', function () {
    $admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->actingAs($admin);

    Volt::test('pages.settings.schedule.index')
        ->set('exc_type', ScheduleExceptionType::Holiday->value)
        ->set('exc_date', '2026-12-25')
        ->set('exc_all_day', true)
        ->set('exc_reason', 'Navidad')
        ->call('addException')
        ->assertHasNoErrors();

    $exception = ScheduleException::query()->where('reason', 'Navidad')->firstOrFail();

    // Lima = UTC-5: 00:00 local = 05:00 UTC; el día siguiente a las 05:00 UTC.
    expect($exception->starts_at->format('Y-m-d H:i'))->toBe('2026-12-25 05:00')
        ->and($exception->ends_at->format('Y-m-d H:i'))->toBe('2026-12-26 05:00')
        ->and($exception->created_by)->toBe($admin->id);
});

test('un sillón nuevo no repite nombre dentro de la clínica', function () {
    $admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->actingAs($admin);

    Volt::test('pages.settings.schedule.index')
        ->set('room_name', 'Sillón 3')
        ->set('room_color', '#0F766E')
        ->call('addRoom')
        ->assertHasNoErrors();

    Volt::test('pages.settings.schedule.index')
        ->set('room_name', 'Sillón 3')
        ->set('room_color', '#1D4ED8')
        ->call('addRoom')
        ->assertHasErrors(['room_name']);

    expect(Room::query()->where('name', 'Sillón 3')->count())->toBe(1);
});

test('el horario por profesional solo admite odontólogos', function () {
    $admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);
    $dentist = User::factory()->create(['cop_number' => '12345'])->assignRole(UserRole::Dentist->value);
    $this->actingAs($admin);

    Volt::test('pages.settings.schedule.index')
        ->set('pro_user_id', $assistant->id)
        ->set('pro_weekday', 1)
        ->set('pro_start', '09:00')
        ->set('pro_end', '13:00')
        ->call('addProfessionalTurn')
        ->assertHasErrors(['pro_user_id']);

    Volt::test('pages.settings.schedule.index')
        ->set('pro_user_id', $dentist->id)
        ->set('pro_weekday', 1)
        ->set('pro_start', '09:00')
        ->set('pro_end', '13:00')
        ->call('addProfessionalTurn')
        ->assertHasNoErrors();

    expect(ProfessionalSchedule::query()->where('user_id', $dentist->id)->count())->toBe(1);
});

test('recepción y asistente no pueden abrir horarios', function (UserRole $role) {
    $user = User::factory()->create()->assignRole($role->value);
    $this->actingAs($user);

    $this->get(route('settings.schedule.index'))->assertForbidden();
})->with([UserRole::Receptionist, UserRole::Assistant]);

test('un turno de otra clínica no se puede borrar', function () {
    $admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->actingAs($admin);

    $otherClinic = Clinic::query()->create(['trade_name' => 'Remota']);
    $foreignTurn = ClinicHour::query()->withoutGlobalScopes()->create([
        'clinic_id' => $otherClinic->id,
        'weekday' => 3,
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
    ]);

    expect(fn () => Volt::test('pages.settings.schedule.index')->call('deleteTurn', $foreignTurn->id))
        ->toThrow(ModelNotFoundException::class);

    expect(ClinicHour::query()->withoutGlobalScopes()->whereKey($foreignTurn->id)->exists())->toBeTrue();
});

test('agregar un turno deja registro en auditoría', function () {
    $admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->actingAs($admin);

    Volt::test('pages.settings.schedule.index')
        ->set('turn_weekday', 4)
        ->set('turn_start', '08:00')
        ->set('turn_end', '10:00')
        ->call('addTurn')
        ->assertHasNoErrors();

    expect(AuditLog::query()->where('action', 'settings.schedule.updated')->where('clinic_id', 1)->exists())->toBeTrue();
});

<?php

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('el equipo crea un asistente que debe cambiar su contraseña', function () {
    $admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->actingAs($admin);

    Volt::test('pages.settings.team.form')
        ->set('name', 'Ana Pérez')
        ->set('email', 'ana@consultorio.test')
        ->set('role', UserRole::Assistant->value)
        ->set('agenda_color', '#0E7490')
        ->set('password', 'temporal123')
        ->set('password_confirmation', 'temporal123')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('settings.team.index'));

    $ana = User::query()->where('email', 'ana@consultorio.test')->first();

    expect($ana)->not->toBeNull()
        ->and($ana->must_change_password)->toBeTrue()
        ->and($ana->hasRole(UserRole::Assistant->value))->toBeTrue();

    $this->actingAs($ana);

    $this->get(route('dashboard'))->assertRedirect(route('password.change'));

    Volt::test('pages.auth.change-password')
        ->set('current_password', 'temporal123')
        ->set('password', 'claveNueva12')
        ->set('password_confirmation', 'claveNueva12')
        ->call('update')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard'));

    expect($ana->refresh()->must_change_password)->toBeFalse();
    $this->get(route('dashboard'))->assertOk();
});

test('un odontólogo sin COP y un color repetido se rechazan', function () {
    $admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->actingAs($admin);

    Volt::test('pages.settings.team.form')
        ->set('name', 'Luis Rojas')
        ->set('email', 'luis@consultorio.test')
        ->set('role', UserRole::Dentist->value)
        ->set('agenda_color', '#1E293B')
        ->set('password', 'temporal123')
        ->set('password_confirmation', 'temporal123')
        ->call('save')
        ->assertHasErrors(['cop_number']);

    Volt::test('pages.settings.team.form')
        ->set('name', 'Luis Rojas')
        ->set('email', 'luis@consultorio.test')
        ->set('role', UserRole::Dentist->value)
        ->set('cop_number', '12345')
        ->set('agenda_color', '#1E293B')
        ->set('password', 'temporal123')
        ->set('password_confirmation', 'temporal123')
        ->call('save')
        ->assertHasNoErrors();

    Volt::test('pages.settings.team.form')
        ->set('name', 'María Díaz')
        ->set('email', 'maria@consultorio.test')
        ->set('role', UserRole::Dentist->value)
        ->set('cop_number', '54321')
        ->set('agenda_color', '#1E293B')
        ->set('password', 'temporal123')
        ->set('password_confirmation', 'temporal123')
        ->call('save')
        ->assertHasErrors(['agenda_color']);
});

test('el último administrador no se puede degradar ni desactivar', function () {
    $admin = User::query()->where('email', 'admin@consultorio.test')->firstOrFail();
    $admin->forceFill(['agenda_color' => '#2563EB'])->save();
    $this->actingAs($admin);

    Volt::test('pages.settings.team.form', ['user' => $admin])
        ->set('role', UserRole::Dentist->value)
        ->set('cop_number', '12345')
        ->set('agenda_color', '#2563EB')
        ->call('save')
        ->assertHasErrors(['role']);

    expect($admin->refresh()->hasRole(UserRole::Admin->value))->toBeTrue();

    Volt::test('pages.settings.team.form', ['user' => $admin])
        ->set('role', UserRole::Admin->value)
        ->set('agenda_color', '#2563EB')
        ->set('is_active', false)
        ->call('save')
        ->assertHasErrors(['is_active']);

    expect($admin->refresh()->is_active)->toBeTrue();
});

test('la casilla da la agenda de todos solo a ese odontólogo y queda en auditoría', function () {
    $admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->actingAs($admin);

    $save = function (string $email, bool $all) {
        Volt::test('pages.settings.team.form')
            ->set('name', 'Odontólogo '.$email)
            ->set('email', $email)
            ->set('role', UserRole::Dentist->value)
            ->set('cop_number', '12345')
            ->set('agenda_color', $email === 'uno@consultorio.test' ? '#7C3AED' : '#BE185D')
            ->set('seesAllAgendas', $all)
            ->set('password', 'temporal123')
            ->set('password_confirmation', 'temporal123')
            ->call('save')
            ->assertHasNoErrors();
    };

    $save('uno@consultorio.test', true);
    $save('dos@consultorio.test', false);

    $one = User::query()->where('email', 'uno@consultorio.test')->firstOrFail();
    $two = User::query()->where('email', 'dos@consultorio.test')->firstOrFail();

    expect($one->hasDirectPermission('appointments.view_all'))->toBeTrue()
        ->and($two->hasDirectPermission('appointments.view_all'))->toBeFalse()
        ->and(AuditLog::query()->where('action', 'user.permission_changed')->where('user_id', $admin->id)->exists())->toBeTrue();
});

test('desactivar cierra las sesiones guardadas', function () {
    $admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $dentist->forceFill(['agenda_color' => '#64748B', 'cop_number' => '11111'])->save();

    DB::table('sessions')->insert([
        'id' => 'sess-dentist',
        'user_id' => $dentist->id,
        'payload' => 'x',
        'last_activity' => time(),
    ]);

    $this->actingAs($admin);

    Volt::test('pages.settings.team.form', ['user' => $dentist])
        ->set('is_active', false)
        ->call('save')
        ->assertHasNoErrors();

    expect($dentist->refresh()->is_active)->toBeFalse()
        ->and(DB::table('sessions')->where('user_id', $dentist->id)->exists())->toBeFalse()
        ->and($dentist->futureAppointments())->toBeEmpty();
});

test('la auditoría muestra el login en hora de Lima', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 15:30:00', 'UTC'));

    $admin = User::factory()->create()->assignRole(UserRole::Admin->value);

    Volt::test('pages.auth.login')
        ->set('form.email', $admin->email)
        ->set('form.password', 'password')
        ->call('login');

    $this->actingAs($admin);

    $this->get(route('settings.audit.index'))
        ->assertOk()
        ->assertSee('15/06/2026 10:30')
        ->assertSee('auth.login');
});

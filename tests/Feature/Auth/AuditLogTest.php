<?php

use App\Models\AuditLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Volt\Volt;

test('un login exitoso queda en auditoría y marca last_login_at', function () {
    $user = User::factory()->create();

    expect($user->refresh())
        ->cop_number->toBeNull()
        ->must_change_password->toBeFalse()
        ->is_active->toBeTrue()
        ->locale->toBe('es_PE')
        ->last_login_at->toBeNull();

    Volt::test('pages.auth.login')
        ->set('form.email', $user->email)
        ->set('form.password', 'password')
        ->call('login')
        ->assertHasNoErrors();

    $log = AuditLog::query()->where('action', 'auth.login')->first();

    expect($log)->not->toBeNull()
        ->and($log->user_id)->toBe($user->id)
        ->and($log->actor_type)->toBe('user')
        ->and($log->ip)->not->toBeEmpty()
        ->and($user->refresh()->last_login_at)->not->toBeNull();
});

test('un login fallido queda en auditoría sin la contraseña', function () {
    $user = User::factory()->create();

    Volt::test('pages.auth.login')
        ->set('form.email', $user->email)
        ->set('form.password', 'wrong-password')
        ->call('login')
        ->assertHasErrors();

    $log = AuditLog::query()->where('action', 'auth.login_failed')->first();

    expect($log)->not->toBeNull()
        ->and($log->new_values['email'] ?? null)->toBe($user->email)
        ->and($log->new_values)->not->toHaveKey('password')
        ->and($user->refresh()->last_login_at)->toBeNull();
});

test('el logout queda en auditoría', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    Volt::test('layout.navigation')->call('logout');

    expect(AuditLog::query()->where('action', 'auth.logout')->where('user_id', $user->id)->exists())->toBeTrue();
});

test('la hora de login se guarda en UTC', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 15:30:00', 'UTC'));

    $user = User::factory()->create();

    Volt::test('pages.auth.login')
        ->set('form.email', $user->email)
        ->set('form.password', 'password')
        ->call('login')
        ->assertHasNoErrors();

    $rawLogin = DB::table('users')->where('id', $user->id)->value('last_login_at');
    $rawAudit = DB::table('audit_logs')->where('action', 'auth.login')->value('created_at');

    expect(substr((string) $rawLogin, 0, 19))->toBe('2026-06-15 15:30:00')
        ->and(substr((string) $rawAudit, 0, 19))->toBe('2026-06-15 15:30:00');
});

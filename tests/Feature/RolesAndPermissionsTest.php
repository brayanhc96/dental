<?php

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('siembra cuatro roles y el catálogo de permisos', function () {
    expect(Role::query()->pluck('name')->sort()->values()->all())
        ->toBe(['admin', 'assistant', 'dentist', 'receptionist'])
        ->and(Permission::query()->count())->toBe(47); // 47 = 45 + inventory.view/manage (Brief K, 2026-11-10); antes: + recalls.view, reports.view, payments.view (F1-CRM/REP 2026-10-14) + display_screens.manage (pantalla TV) + odontogram.view (asistente solo lectura)
});

test('el odontólogo ve su agenda y puede anular hallazgos del odontograma', function () {
    $user = User::factory()->create()->assignRole(UserRole::Dentist->value);

    expect($user->can('appointments.view_own'))->toBeTrue()
        ->and($user->can('appointments.view_all'))->toBeFalse()
        ->and($user->can('payments.create'))->toBeFalse()
        ->and($user->can('odontogram.void_finding'))->toBeTrue();
});

test('recepción cobra y no anula cobros ni ve la historia hasta que se le conceda', function () {
    $user = User::factory()->create()->assignRole(UserRole::Receptionist->value);

    expect($user->can('payments.create'))->toBeTrue()
        ->and($user->can('payments.void'))->toBeFalse()
        ->and($user->can('clinical.view'))->toBeFalse();

    $user->givePermissionTo('clinical.view');

    expect($user->can('clinical.view'))->toBeTrue();
});

test('el asistente marca el odontograma y no ve montos', function () {
    $user = User::factory()->create()->assignRole(UserRole::Assistant->value);

    expect($user->can('odontogram.edit'))->toBeFalse() // retirado al asistente (solo lectura, 2026-10-10)
        ->and($user->can('odontogram.view'))->toBeTrue()
        ->and($user->can('clinical.view'))->toBeFalse()
        ->and($user->can('clinical.edit'))->toBeFalse()
        ->and($user->can('clinical.alerts.view'))->toBeTrue()
        ->and($user->can('quotes.manage'))->toBeFalse()
        ->and($user->can('payments.create'))->toBeFalse()
        ->and($user->can('prices.override'))->toBeFalse();
});

test('el administrador puede todo', function () {
    $user = User::factory()->create()->assignRole(UserRole::Admin->value);

    expect($user->can('users.manage'))->toBeTrue()
        ->and($user->can('audit.view'))->toBeTrue();
});

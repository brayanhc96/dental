<?php

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('la caja se enlaza solo a quien puede abrirla y apunta a la ruta real', function () {
    $receptionist = User::factory()->create()->assignRole(UserRole::Receptionist->value);
    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);

    $this->actingAs($receptionist)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('href="'.route('cash.session').'"', false)
        ->assertDontSee('cash.index');

    $this->actingAs($assistant)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('href="'.route('cash.session').'"', false);
});

test('ajustes solo aparece a quien tiene alguna sección de configuración', function () {
    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);
    $admin = User::factory()->create()->assignRole(UserRole::Admin->value);

    $this->actingAs($assistant)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('href="'.route('settings.index').'"', false);

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('href="'.route('settings.index').'"', false);
});

test('las rutas de navegación existen', function () {
    expect(route('cash.session'))->toEndWith('/finanzas/caja')
        ->and(route('settings.services.index'))->toEndWith('/configuracion/servicios')
        ->and(route('settings.schedule.index'))->toEndWith('/configuracion/horarios');
});

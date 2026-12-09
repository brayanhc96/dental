<?php

/*
 * Verificación final del retome Craft (2026-12-04): el seed completo funciona, cada pantalla
 * nueva carga para el administrador y el menú enlaza los módulos nuevos según los permisos.
 */

use App\Enums\UserRole;
use App\Models\Patient;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    // Siembra como `php artisan db:seed`: DatabaseSeeder corre sin eventos de modelo.
    $this->seed(DatabaseSeeder::class);
});

test('el seed completo crea los permisos de todos los módulos y los reparte por rol', function () {
    expect(Permission::query()->whereIn('name', [
        'expenses.view', 'inventory.view', 'lab_orders.view', 'prescriptions.view', 'medication_catalog.view',
        'media.documents.read', 'notifications.settings.read', 'patients_clinical.medical.read',
    ])->count())->toBe(8);

    $dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);

    expect($dentist->can('prescriptions.write'))->toBeTrue()
        ->and($dentist->can('lab_orders.view'))->toBeTrue()
        ->and($dentist->can('expenses.view'))->toBeFalse()
        ->and($assistant->can('inventory.view'))->toBeTrue()
        ->and($assistant->can('patients_clinical.medical.read'))->toBeFalse();
});

test('el administrador abre cada pantalla de los módulos nuevos', function () {
    $admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $patient = Patient::factory()->create();

    $this->actingAs($admin);

    foreach ([
        route('expenses.index'),
        route('inventory.index'),
        route('inventory.consumables'),
        route('lab-orders.index'),
        route('contacts.index'),
        route('reports.index'),
        route('settings.index'),
        route('settings.medications.index'),
        route('settings.prescription-templates.index'),
        route('settings.notifications.index'),
        route('patients.show', $patient),
        route('patients.prescriptions', $patient),
        route('patients.medical-history', $patient),
        route('patients.budget', $patient),
        route('appointments.index'),
    ] as $url) {
        $this->get($url)->assertOk();
    }
});

test('el menú del administrador enlaza Gastos, Inventario, Laboratorio, Reportes y Configuración', function () {
    $admin = User::factory()->create()->assignRole(UserRole::Admin->value);

    $response = $this->actingAs($admin)->get(route('dashboard'))->assertOk();

    foreach (['expenses.index', 'inventory.index', 'lab-orders.index', 'reports.index', 'settings.index'] as $name) {
        $response->assertSee('href="'.route($name).'"', false);
    }
});

test('el odontólogo ve Configuración por medicamentos y recetas, y no ve Gastos ni Reportes', function () {
    $dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);

    $this->actingAs($dentist)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('href="'.route('settings.index').'"', false)
        ->assertSee('href="'.route('inventory.index').'"', false)
        ->assertSee('href="'.route('lab-orders.index').'"', false)
        ->assertDontSee('href="'.route('expenses.index').'"', false)
        ->assertDontSee('href="'.route('reports.index').'"', false);

    $this->get(route('settings.index'))
        ->assertOk()
        ->assertSee(route('settings.medications.index'), false)
        ->assertSee(route('settings.prescription-templates.index'), false);

    // Sin Gate::before: comprueba los nombres de permiso reales de las rutas.
    $this->get(route('settings.medications.index'))->assertOk();
    $this->get(route('settings.prescription-templates.index'))->assertOk();
    $this->get(route('expenses.index'))->assertForbidden();
});

test('recepción y asistente no ganan Configuración en el menú (barra móvil de 5 accesos intacta)', function () {
    foreach ([UserRole::Receptionist, UserRole::Assistant] as $role) {
        $user = User::factory()->create()->assignRole($role->value);

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('href="'.route('settings.index').'"', false);
    }
});

test('el asistente ve Inventario y Laboratorio pero no Gastos ni Caja', function () {
    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);

    $this->actingAs($assistant)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('href="'.route('inventory.index').'"', false)
        ->assertSee('href="'.route('lab-orders.index').'"', false)
        ->assertDontSee('href="'.route('expenses.index').'"', false)
        ->assertDontSee('href="'.route('cash.session').'"', false);

    $this->get(route('expenses.index'))->assertForbidden();
});

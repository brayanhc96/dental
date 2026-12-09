<?php

namespace Database\Seeders\Permissions;

use App\Enums\UserRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Gastos del consultorio (2026-12-03). Solo el administrador: no se cambia el reparto de los demás roles.
 */
class ExpensesPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (['expenses.view', 'expenses.manage'] as $name) {
            Permission::findOrCreate($name);
        }

        // DatabaseSeeder usa WithoutModelEvents: sin eventos Spatie no vacía su caché al crear permisos.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Role::findByName(UserRole::Admin->value)->givePermissionTo(['expenses.view', 'expenses.manage']);
    }
}

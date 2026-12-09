<?php

namespace Database\Seeders\Permissions;

use App\Enums\UserRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Inventario + insumos por tratamiento (2026-12-04). Reparto como DentalPin:
 * inventario lo ve y ajusta todo el equipo (dato operativo); los vínculos tratamiento→insumo
 * los gestiona el administrador y el odontólogo solo los ve. Solo AÑADE permisos; no quita ninguno.
 */
class InventoryPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $all = ['inventory.view', 'inventory.manage', 'treatment_consumables.view', 'treatment_consumables.manage'];

        foreach ($all as $name) {
            Permission::findOrCreate($name);
        }

        // DatabaseSeeder usa WithoutModelEvents: sin eventos Spatie no vacía su caché al crear permisos.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Role::findByName(UserRole::Admin->value)->givePermissionTo($all);
        Role::findByName(UserRole::Dentist->value)->givePermissionTo(['inventory.view', 'inventory.manage', 'treatment_consumables.view']);
        Role::findByName(UserRole::Receptionist->value)->givePermissionTo(['inventory.view', 'inventory.manage']);
        Role::findByName(UserRole::Assistant->value)->givePermissionTo(['inventory.view', 'inventory.manage']);
    }
}

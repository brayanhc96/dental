<?php

namespace Database\Seeders\Permissions;

use App\Enums\UserRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Proveedores + precios por insumo (2026-12-04). Reparto como DentalPin `suppliers` / `supplier_items`:
 * admin todo; odontólogo solo consulta; recepción y asistente consultan y gestionan.
 * Solo AÑADE permisos; no quita ninguno.
 */
class SuppliersPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $view = ['suppliers.view', 'supplier_items.view'];
        $all = [...$view, 'suppliers.manage', 'supplier_items.manage'];

        foreach ($all as $name) {
            Permission::findOrCreate($name);
        }

        // DatabaseSeeder usa WithoutModelEvents: sin eventos Spatie no vacía su caché al crear permisos.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Role::findByName(UserRole::Admin->value)->givePermissionTo($all);
        Role::findByName(UserRole::Dentist->value)->givePermissionTo($view);
        Role::findByName(UserRole::Receptionist->value)->givePermissionTo($all);
        Role::findByName(UserRole::Assistant->value)->givePermissionTo($all);
    }
}

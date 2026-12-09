<?php

namespace Database\Seeders\Permissions;

use App\Enums\UserRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Órdenes de compra + sugerencias de reposición (2026-12-04). Reparto como DentalPin `purchase_orders` /
 * `inventory_reorder`: admin todo; odontólogo solo consulta; recepción y asistente consultan y gestionan
 * (la recepción lleva las compras). Solo AÑADE permisos; no quita ninguno.
 */
class PurchaseOrdersPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $view = ['purchase_orders.view', 'inventory_reorder.view'];
        $all = [...$view, 'purchase_orders.manage', 'inventory_reorder.manage'];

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

<?php

namespace Database\Seeders\Permissions;

use App\Enums\UserRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Órdenes de laboratorio + directorio de contactos (2026-12-04). Reparto como DentalPin:
 * órdenes las ven y gestionan los cuatro roles; el directorio lo gestionan admin, recepción y asistente,
 * y el odontólogo solo lo consulta. Solo AÑADE permisos; no quita ninguno.
 */
class LabOrdersPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $all = ['lab_orders.view', 'lab_orders.manage', 'contacts.view', 'contacts.manage'];

        foreach ($all as $name) {
            Permission::findOrCreate($name);
        }

        // DatabaseSeeder usa WithoutModelEvents: sin eventos Spatie no vacía su caché al crear permisos.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Role::findByName(UserRole::Admin->value)->givePermissionTo($all);
        Role::findByName(UserRole::Dentist->value)->givePermissionTo(['lab_orders.view', 'lab_orders.manage', 'contacts.view']);
        Role::findByName(UserRole::Receptionist->value)->givePermissionTo($all);
        Role::findByName(UserRole::Assistant->value)->givePermissionTo($all);
    }
}

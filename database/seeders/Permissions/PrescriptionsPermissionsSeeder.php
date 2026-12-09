<?php

namespace Database\Seeders\Permissions;

use App\Enums\UserRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Recetas como entidad + catálogo de medicamentos (2026-12-04). Reparto como DentalPin:
 * - recetas: los cuatro roles las ven; admin y odontólogo las redactan y emiten/anulan
 *   (`prescriptions.issue` ya existía en PdfPermissionsSeeder; aquí solo se asegura).
 * - catálogo: admin lo gestiona; odontólogo lo consulta (para autocompletar recetas).
 * Solo AÑADE permisos; no quita ninguno.
 */
class PrescriptionsPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $all = [
            'prescriptions.view',
            'prescriptions.write',
            'prescriptions.issue',
            'medication_catalog.view',
            'medication_catalog.manage',
        ];

        foreach ($all as $name) {
            Permission::findOrCreate($name);
        }

        // DatabaseSeeder usa WithoutModelEvents: sin eventos Spatie no vacía su caché al crear permisos.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Role::findByName(UserRole::Admin->value)->givePermissionTo($all);
        Role::findByName(UserRole::Dentist->value)->givePermissionTo([
            'prescriptions.view', 'prescriptions.write', 'prescriptions.issue', 'medication_catalog.view',
        ]);
        Role::findByName(UserRole::Receptionist->value)->givePermissionTo(['prescriptions.view']);
        Role::findByName(UserRole::Assistant->value)->givePermissionTo(['prescriptions.view']);
    }
}

<?php

namespace Database\Seeders\Permissions;

use App\Enums\UserRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Ortodoncia (2026-12-04), mismos nombres y reparto que DentalPin `orthodontics`:
 * - admin: todo;
 * - odontólogo: leer y escribir casos, registrar controles y editar catálogos;
 * - asistente: leer y escribir casos (abrir caso, cambiar estado) — como la referencia;
 * - recepción: solo leer (el diagnóstico y las observaciones clínicas se ocultan sin `clinical.view`).
 * El higienista de la referencia no existe aquí. Solo AÑADE permisos; no quita ninguno.
 */
class OrthodonticsPermissionsSeeder extends Seeder
{
    public const ALL = [
        'orthodontics.cases.read',
        'orthodontics.cases.write',
        'orthodontics.controls.write',
        'orthodontics.settings.manage',
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::ALL as $name) {
            Permission::findOrCreate($name);
        }

        // DatabaseSeeder usa WithoutModelEvents: sin eventos Spatie no vacía su caché al crear permisos.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Role::findByName(UserRole::Admin->value)->givePermissionTo(self::ALL);
        Role::findByName(UserRole::Dentist->value)->givePermissionTo(self::ALL);
        Role::findByName(UserRole::Assistant->value)->givePermissionTo(['orthodontics.cases.read', 'orthodontics.cases.write']);
        Role::findByName(UserRole::Receptionist->value)->givePermissionTo(['orthodontics.cases.read']);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}

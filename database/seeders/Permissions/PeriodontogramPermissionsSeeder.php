<?php

namespace Database\Seeders\Permissions;

use App\Enums\UserRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Periodontograma (2026-12-04), mismos nombres que DentalPin: periodontogram.read / periodontogram.write.
 * Reparto de la referencia adaptado a los 4 roles: admin y odontólogo leen y registran; asistente solo lee
 * (igual que su acceso de solo lectura al odontograma); recepción sin acceso. DentalPin da write al higienista,
 * rol que aquí no existe. Solo AÑADE permisos; no quita ninguno.
 */
class PeriodontogramPermissionsSeeder extends Seeder
{
    public const ALL = ['periodontogram.read', 'periodontogram.write'];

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
        Role::findByName(UserRole::Assistant->value)->givePermissionTo(['periodontogram.read']);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}

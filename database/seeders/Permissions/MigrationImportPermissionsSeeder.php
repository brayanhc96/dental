<?php

namespace Database\Seeders\Permissions;

use App\Enums\UserRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Importación de pacientes desde Excel/CSV (2026-12-04). Igual que DentalPin: solo el administrador
 * (job.read ver, job.write subir y validar, job.execute confirmar la importación).
 */
class MigrationImportPermissionsSeeder extends Seeder
{
    public const ALL = ['migration_import.job.read', 'migration_import.job.write', 'migration_import.job.execute'];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::ALL as $name) {
            Permission::findOrCreate($name);
        }

        // DatabaseSeeder usa WithoutModelEvents: sin eventos Spatie no vacía su caché al crear permisos.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Role::findByName(UserRole::Admin->value)->givePermissionTo(self::ALL);
    }
}

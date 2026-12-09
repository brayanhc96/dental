<?php

namespace Database\Seeders\Permissions;

use App\Enums\UserRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Diario de actividad (réplica DentalPin `activity_journal`): solo lectura, y por defecto solo admin,
 * porque registra qué hizo cada miembro del equipo. Solo AÑADE el permiso.
 */
class ActivityJournalPermissionsSeeder extends Seeder
{
    public const READ = 'activity_journal.read';

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::findOrCreate(self::READ);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Role::findByName(UserRole::Admin->value)->givePermissionTo(self::READ);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}

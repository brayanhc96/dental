<?php

namespace Database\Seeders\Permissions;

use App\Enums\UserRole;
use Database\Seeders\Concerns\RefreshesSpatiePermissionCache;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * quotes.manage y quotes.accept ya los reparte RolesAndPermissionsSeeder
 * (admin y odontólogo). El asistente no lleva montos: no recibe ninguno.
 * Ejecutar después de RolesAndPermissionsSeeder.
 */
class BudgetPermissionsSeeder extends Seeder
{
    use RefreshesSpatiePermissionCache;

    public function run(): void
    {
        Permission::findOrCreate('quotes.manage');
        Permission::findOrCreate('quotes.accept');

        $this->refreshSpatiePermissionCache();

        $assistant = Role::findByName(UserRole::Assistant->value);
        $assistant->revokePermissionTo(['quotes.manage', 'quotes.accept']);
    }
}

<?php

namespace Database\Seeders\Permissions;

use App\Enums\UserRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * quotes.manage y quotes.accept ya los reparte RolesAndPermissionsSeeder
 * (admin y odontólogo). El asistente no lleva montos: no recibe ninguno.
 * Ejecutar después de RolesAndPermissionsSeeder.
 */
class BudgetPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::findOrCreate('quotes.manage');
        Permission::findOrCreate('quotes.accept');

        $assistant = Role::findByName(UserRole::Assistant->value);
        $assistant->revokePermissionTo(['quotes.manage', 'quotes.accept']);
    }
}

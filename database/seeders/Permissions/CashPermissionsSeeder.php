<?php

namespace Database\Seeders\Permissions;

use App\Enums\UserRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class CashPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::findOrCreate('payments.view');

        // DatabaseSeeder usa WithoutModelEvents: sin eventos Spatie no vacía su caché al crear permisos.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ([UserRole::Admin, UserRole::Receptionist] as $role) {
            Role::findByName($role->value)->givePermissionTo('payments.view');
        }

        $assistant = Role::findByName(UserRole::Assistant->value);
        $assistant?->revokePermissionTo(['payments.view', 'payments.create', 'payments.void', 'cash.open_close']);
    }
}

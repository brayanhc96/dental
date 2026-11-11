<?php

namespace Database\Seeders\Permissions;

use App\Enums\UserRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class PrescriptionsPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::findOrCreate('prescriptions.view');
        Permission::findOrCreate('prescriptions.issue');

        Role::findByName(UserRole::Admin->value)->givePermissionTo([
            'prescriptions.view',
            'prescriptions.issue',
        ]);
        Role::findByName(UserRole::Dentist->value)->givePermissionTo([
            'prescriptions.view',
            'prescriptions.issue',
        ]);
        Role::findByName(UserRole::Assistant->value)->givePermissionTo('prescriptions.view');
    }
}

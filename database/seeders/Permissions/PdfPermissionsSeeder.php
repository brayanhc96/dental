<?php

namespace Database\Seeders\Permissions;

use App\Enums\UserRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class PdfPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::findOrCreate('prescriptions.issue');
        Permission::findOrCreate('documents.issue');

        // DatabaseSeeder usa WithoutModelEvents: sin eventos Spatie no vacía su caché al crear permisos.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ([UserRole::Admin, UserRole::Dentist] as $role) {
            Role::findByName($role->value)->givePermissionTo([
                'prescriptions.issue',
                'documents.issue',
            ]);
        }
    }
}

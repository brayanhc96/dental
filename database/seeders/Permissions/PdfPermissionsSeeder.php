<?php

namespace Database\Seeders\Permissions;

use App\Enums\UserRole;
use Database\Seeders\Concerns\RefreshesSpatiePermissionCache;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class PdfPermissionsSeeder extends Seeder
{
    use RefreshesSpatiePermissionCache;

    public function run(): void
    {
        Permission::findOrCreate('prescriptions.issue');
        Permission::findOrCreate('documents.issue');

        $this->refreshSpatiePermissionCache();

        foreach ([UserRole::Admin, UserRole::Dentist] as $role) {
            Role::findByName($role->value)->givePermissionTo([
                'prescriptions.issue',
                'documents.issue',
            ]);
        }
    }
}

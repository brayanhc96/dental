<?php

namespace Database\Seeders\Permissions;

use App\Enums\UserRole;
use Database\Seeders\Concerns\RefreshesSpatiePermissionCache;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class CashPermissionsSeeder extends Seeder
{
    use RefreshesSpatiePermissionCache;

    public function run(): void
    {
        Permission::findOrCreate('payments.view');

        $this->refreshSpatiePermissionCache();

        foreach ([UserRole::Admin, UserRole::Receptionist] as $role) {
            Role::findByName($role->value)->givePermissionTo('payments.view');
        }

        $assistant = Role::findByName(UserRole::Assistant->value);
        $assistant?->revokePermissionTo(['payments.view', 'payments.create', 'payments.void', 'cash.open_close']);
    }
}

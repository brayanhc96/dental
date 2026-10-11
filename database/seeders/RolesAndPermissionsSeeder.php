<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    /** Nombres del Prompt 1. El reparto por rol sigue la decisión de 4 roles (admin, odontólogo, recepción, asistente). */
    private const PERMISSIONS = [
        'patients.view', 'patients.create', 'patients.update', 'patients.archive', 'patients.merge',
        'clinical.view', 'clinical.edit', 'clinical.alerts.view',
        'odontogram.edit', 'odontogram.void_finding', 'odontogram.close',
        'plans.view', 'plans.manage', 'quotes.view', 'quotes.manage', 'quotes.send', 'quotes.accept', 'prices.override',
        'appointments.view_own', 'appointments.view_all', 'appointments.manage', 'online_bookings.decide',
        'payments.create', 'payments.void', 'cash.open_close',
        'sales_documents.issue', 'sales_documents.credit_note',
        'recalls.manage', 'messages.send_link',
        'reports.view_own', 'reports.view_all',
        'settings.manage', 'tax_settings.manage', 'integrations.manage', 'services.manage',
        'portal.manage', 'patient_update_requests.review', 'portal_codes.deliver',
        'users.manage', 'audit.view',
        'display_screens.manage',
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $name) {
            Permission::findOrCreate($name);
        }

        $this->role(UserRole::Admin, self::PERMISSIONS);
        $this->role(UserRole::Dentist, [
            'patients.view', 'patients.update',
            'clinical.view', 'clinical.edit',
            'odontogram.edit', 'odontogram.void_finding', 'odontogram.close',
            'plans.view', 'plans.manage', 'quotes.view', 'quotes.manage', 'quotes.send', 'quotes.accept',
            'appointments.view_own', 'appointments.manage',
            'reports.view_own',
        ]);
        $this->role(UserRole::Receptionist, [
            'patients.view', 'patients.create', 'patients.update',
            'clinical.alerts.view',
            'appointments.view_own', 'appointments.view_all', 'appointments.manage', 'online_bookings.decide',
            'payments.create', 'cash.open_close',
            'plans.view', 'quotes.view', 'quotes.send', 'quotes.accept',
            'sales_documents.issue',
            'recalls.manage', 'messages.send_link',
        ]);
        $this->role(UserRole::Assistant, [
            'patients.view', 'plans.view', 'quotes.view',
            'clinical.alerts.view',
            'odontogram.edit',
            'appointments.view_own', 'appointments.view_all', 'appointments.manage',
        ]);

        $admin = User::query()
            ->withoutGlobalScope('clinic')
            ->where('email', 'admin@consultorio.test')
            ->first();

        if (! $admin instanceof User) {
            $admin = new User;
            $admin->forceFill([
                'email' => 'admin@consultorio.test',
                'name' => 'Administrador',
                'password' => 'password',
                'clinic_id' => 1,
                'is_active' => true,
            ])->save();
        }

        $admin->assignRole(UserRole::Admin->value);
    }

    /** @param  list<string>  $permissions */
    private function role(UserRole $role, array $permissions): void
    {
        Role::findOrCreate($role->value)->syncPermissions($permissions);
    }
}

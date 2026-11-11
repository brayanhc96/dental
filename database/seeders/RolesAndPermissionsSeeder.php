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
        'odontogram.view', 'odontogram.edit', 'odontogram.void_finding', 'odontogram.close',
        'plans.view', 'plans.manage', 'quotes.view', 'quotes.manage', 'quotes.send', 'quotes.accept', 'prices.override',
        'appointments.view_own', 'appointments.view_all', 'appointments.manage', 'online_bookings.decide',
        'payments.create', 'payments.void', 'cash.open_close',
        'sales_documents.issue', 'sales_documents.credit_note',
        'recalls.view', 'recalls.manage', 'messages.send_link',
        'reports.view', 'reports.view_own', 'reports.view_all', 'payments.view',
        'settings.manage', 'tax_settings.manage', 'integrations.manage', 'services.manage',
        'portal.manage', 'patient_update_requests.review', 'portal_codes.deliver',
        'users.manage', 'audit.view',
        'display_screens.manage',
        'periodontogram.view', 'periodontogram.edit',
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
            'periodontogram.view', 'periodontogram.edit',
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
            'recalls.view', 'recalls.manage', 'messages.send_link',
        ]);
        $this->role(UserRole::Assistant, [
            'patients.view', 'plans.view', 'quotes.view',
            'clinical.alerts.view',
            'odontogram.view', // solo lectura del odontograma (decisión 2026-10-10); sin odontogram.edit
            'periodontogram.view', // solo lectura del periodontograma (Brief L); sin periodontogram.edit
            'appointments.view_own', 'appointments.view_all', 'appointments.manage',
        ]);

        $admin = User::query()
            ->withoutGlobalScope('clinic')
            ->firstOrCreate(
                ['email' => 'admin@consultorio.test'],
                ['name' => 'Administrador', 'password' => 'password', 'clinic_id' => 1],
            );
        $admin->assignRole(UserRole::Admin->value);
    }

    /** @param  list<string>  $permissions */
    private function role(UserRole $role, array $permissions): void
    {
        Role::findOrCreate($role->value)->syncPermissions($permissions);
    }
}

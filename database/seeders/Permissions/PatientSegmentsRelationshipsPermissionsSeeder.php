<?php

namespace Database\Seeders\Permissions;

use App\Enums\UserRole;
use App\Services\PatientRelationshipsService;
use App\Services\PatientSegmentsService;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Segmentos y parentescos de paciente (DentalPin `patient_segments` + `patient_relationships`). Solo AÑADE permisos.
 */
class PatientSegmentsRelationshipsPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $all = [
            PatientSegmentsService::READ,
            PatientSegmentsService::WRITE,
            PatientRelationshipsService::READ,
            PatientRelationshipsService::WRITE,
        ];

        foreach ($all as $name) {
            Permission::findOrCreate($name);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $rw = [
            PatientSegmentsService::READ,
            PatientSegmentsService::WRITE,
            PatientRelationshipsService::READ,
            PatientRelationshipsService::WRITE,
        ];

        Role::findByName(UserRole::Admin->value)->givePermissionTo($all);
        Role::findByName(UserRole::Dentist->value)->givePermissionTo($rw);
        Role::findByName(UserRole::Receptionist->value)->givePermissionTo($rw);
        Role::findByName(UserRole::Assistant->value)->givePermissionTo($rw);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}

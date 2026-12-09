<?php

namespace Database\Seeders\Permissions;

use App\Enums\UserRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Anamnesis normalizada (2026-12-04), mismos nombres que DentalPin `patients_clinical`.
 * - medical.read/write (alergias, medicación, enfermedades, cirugías, contexto): admin y odontólogo.
 *   DentalPin da medical.read también a asistente; aquí no, porque el asistente no tiene acceso a la
 *   historia clínica (Ley 29733, mínimo necesario) y solo ve el banner de riesgo.
 * - emergency.read/write (contacto de emergencia): los cuatro roles, como en la referencia.
 * Solo AÑADE permisos; no quita ninguno.
 */
class PatientsClinicalPermissionsSeeder extends Seeder
{
    public const MEDICAL = ['patients_clinical.medical.read', 'patients_clinical.medical.write'];

    public const EMERGENCY = ['patients_clinical.emergency.read', 'patients_clinical.emergency.write'];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $all = [...self::MEDICAL, ...self::EMERGENCY];

        foreach ($all as $name) {
            Permission::findOrCreate($name);
        }

        // DatabaseSeeder usa WithoutModelEvents: sin eventos Spatie no vacía su caché al crear permisos.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Role::findByName(UserRole::Admin->value)->givePermissionTo($all);
        Role::findByName(UserRole::Dentist->value)->givePermissionTo($all);
        Role::findByName(UserRole::Receptionist->value)->givePermissionTo(self::EMERGENCY);
        Role::findByName(UserRole::Assistant->value)->givePermissionTo(self::EMERGENCY);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}

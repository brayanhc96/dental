<?php

namespace Database\Seeders\Permissions;

use App\Enums\UserRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Referencias médicas (réplica DentalPin `medical_reference`), mismos nombres de permiso.
 * Admin todo; odontólogo leer y escribir (decisión clínica); recepción y asistente solo leer.
 * Solo AÑADE permisos.
 */
class MedicalReferencePermissionsSeeder extends Seeder
{
    public const READ = 'medical_reference.read';

    public const WRITE = 'medical_reference.write';

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::findOrCreate(self::READ);
        Permission::findOrCreate(self::WRITE);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Role::findByName(UserRole::Admin->value)->givePermissionTo([self::READ, self::WRITE]);
        Role::findByName(UserRole::Dentist->value)->givePermissionTo([self::READ, self::WRITE]);
        Role::findByName(UserRole::Receptionist->value)->givePermissionTo(self::READ);
        Role::findByName(UserRole::Assistant->value)->givePermissionTo(self::READ);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}

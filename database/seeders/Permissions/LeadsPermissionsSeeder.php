<?php

namespace Database\Seeders\Permissions;

use App\Enums\UserRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Captación de prospectos (réplica DentalPin `leads`), mismos nombres de permiso.
 * Admin todo; odontólogo leer; recepción y asistente leer y escribir.
 * leads.settings.* solo admin a propósito: rotar la clave rompe el formulario de la web hasta pegar la nueva.
 * Solo AÑADE permisos.
 */
class LeadsPermissionsSeeder extends Seeder
{
    public const READ = 'leads.read';

    public const WRITE = 'leads.write';

    public const SETTINGS = ['leads.settings.read', 'leads.settings.write'];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $all = [self::READ, self::WRITE, ...self::SETTINGS];
        foreach ($all as $name) {
            Permission::findOrCreate($name);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Role::findByName(UserRole::Admin->value)->givePermissionTo($all);
        Role::findByName(UserRole::Dentist->value)->givePermissionTo(self::READ);
        Role::findByName(UserRole::Receptionist->value)->givePermissionTo([self::READ, self::WRITE]);
        Role::findByName(UserRole::Assistant->value)->givePermissionTo([self::READ, self::WRITE]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}

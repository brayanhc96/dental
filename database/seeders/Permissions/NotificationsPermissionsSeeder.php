<?php

namespace Database\Seeders\Permissions;

use App\Enums\UserRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Notificaciones por correo (2026-12-04). Reparto como DentalPin `notifications`:
 * admin todo; odontólogo, recepción y asistente ven/editan preferencias del paciente, reenvían y
 * consultan los ajustes; cambiar ajustes y ver el registro de envíos queda para admin.
 * Solo AÑADE permisos; no quita ninguno.
 */
class NotificationsPermissionsSeeder extends Seeder
{
    public const ALL = [
        'notifications.send',
        'notifications.preferences.read',
        'notifications.preferences.write',
        'notifications.settings.read',
        'notifications.settings.write',
        'notifications.logs.read',
    ];

    public const STAFF = [
        'notifications.send',
        'notifications.preferences.read',
        'notifications.preferences.write',
        'notifications.settings.read',
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::ALL as $name) {
            Permission::findOrCreate($name);
        }

        // DatabaseSeeder usa WithoutModelEvents: sin eventos Spatie no vacía su caché al crear permisos.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Role::findByName(UserRole::Admin->value)->givePermissionTo(self::ALL);
        Role::findByName(UserRole::Dentist->value)->givePermissionTo(self::STAFF);
        Role::findByName(UserRole::Receptionist->value)->givePermissionTo(self::STAFF);
        Role::findByName(UserRole::Assistant->value)->givePermissionTo(self::STAFF);
    }
}

<?php

namespace Database\Seeders\Permissions;

use App\Enums\UserRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Personal (réplica DentalPin `staff_tasks` + `staff_attendance`), mismos nombres de permiso.
 * Tareas: todo el equipo lee y escribe (es infraestructura de colaboración, sin datos sensibles).
 * Asistencia: admin, odontólogo, recepción y asistente leen y escriben (el rol «higienista» de
 * DentalPin, solo lectura, no existe aquí). Solo AÑADE permisos; no crea roles.
 */
class StaffPermissionsSeeder extends Seeder
{
    public const TASKS = ['staff_tasks.read', 'staff_tasks.write'];

    public const ATTENDANCE = ['staff_attendance.read', 'staff_attendance.write'];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $all = [...self::TASKS, ...self::ATTENDANCE];
        foreach ($all as $name) {
            Permission::findOrCreate($name);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ([UserRole::Admin, UserRole::Dentist, UserRole::Receptionist, UserRole::Assistant] as $role) {
            Role::findByName($role->value)->givePermissionTo($all);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}

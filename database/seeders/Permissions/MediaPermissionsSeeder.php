<?php

namespace Database\Seeders\Permissions;

use App\Enums\UserRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Módulo media (2026-12-04): permisos con los nombres de DentalPin (`media.documents.*`).
 * Diferencia con la referencia (que da todo también a recepción y asistente): aquí solo admin y
 * odontólogo, porque las fotos y radiografías son historia clínica (Ley 29733) y la galería ya
 * exigía `clinical.view`/`clinical.edit`. Los adjuntos polimórficos (`media.attachments.*`) no se
 * portaron: no hay aún módulo que los use. Solo AÑADE permisos; no quita ninguno.
 */
class MediaPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $all = ['media.documents.read', 'media.documents.write'];

        foreach ($all as $name) {
            Permission::findOrCreate($name);
        }

        // DatabaseSeeder usa WithoutModelEvents: sin eventos Spatie no vacía su caché al crear permisos.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Role::findByName(UserRole::Admin->value)->givePermissionTo($all);
        Role::findByName(UserRole::Dentist->value)->givePermissionTo($all);
    }
}

<?php

namespace Database\Seeders\Permissions;

use App\Enums\UserRole;
use App\Reports\ReportSections;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Módulo reports (2026-12-04): permisos por familia con los nombres de DentalPin
 * (`reports.billing.read`, `reports.budgets.read`, `reports.scheduling.read`, `reports.financial.read`,
 * `reports.patient_stats.read`, `reports.operational.read`).
 *
 * Diferencia con la referencia (que también da familias a odontólogo, recepción y asistente): aquí
 * solo admin, porque /reportes ya exige `reports.view` (solo admin) y hay un test que lo fija.
 * Dar las familias a otros roles es una propuesta anotada en docs/ia/CLAUDE-LOG.md.
 * Solo AÑADE permisos; no quita ninguno.
 */
class ReportsPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (ReportSections::PERMISSIONS as $name) {
            Permission::findOrCreate($name);
        }

        // DatabaseSeeder usa WithoutModelEvents: sin eventos Spatie no vacía su caché al crear permisos.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Role::findByName(UserRole::Admin->value)->givePermissionTo(ReportSections::PERMISSIONS);
    }
}

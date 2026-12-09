<?php

namespace App\Reports;

use App\Models\User;

/**
 * Pestañas del reporte cruzado y el permiso que exige cada una (familias de DentalPin).
 * La entrada a /reportes sigue exigiendo `reports.view` (sin cambios); cada pestaña pide además su familia.
 */
final class ReportSections
{
    public const SUMMARY = 'resumen';

    /** @var array<string, array{label: string, permissions: list<string>}> */
    public const SECTIONS = [
        'resumen' => ['label' => 'Resumen', 'permissions' => []],
        'cobros' => ['label' => 'Cobros', 'permissions' => ['reports.billing.read']],
        'por-cobrar' => ['label' => 'Por cobrar', 'permissions' => ['reports.financial.read']],
        'presupuestos' => ['label' => 'Presupuestos', 'permissions' => ['reports.budgets.read']],
        'agenda' => ['label' => 'Agenda', 'permissions' => ['reports.scheduling.read']],
        'pacientes' => ['label' => 'Pacientes', 'permissions' => ['reports.patient_stats.read']],
        'gastos' => ['label' => 'Gastos', 'permissions' => ['expenses.view']],
    ];

    /** Permisos nuevos del módulo (nombres de la referencia con prefijo `reports.`). */
    public const PERMISSIONS = [
        'reports.billing.read',
        'reports.budgets.read',
        'reports.scheduling.read',
        'reports.financial.read',
        'reports.patient_stats.read',
        'reports.operational.read',
    ];

    public static function allows(?User $user, string $section): bool
    {
        if ($user === null || ! isset(self::SECTIONS[$section])) {
            return false;
        }

        foreach (self::SECTIONS[$section]['permissions'] as $permission) {
            if (! $user->can($permission)) {
                return false;
            }
        }

        return true;
    }

    /** @return array<string, string> slug => etiqueta, solo las que el usuario puede ver */
    public static function visibleTo(?User $user): array
    {
        $out = [];
        foreach (self::SECTIONS as $slug => $section) {
            if (self::allows($user, $slug)) {
                $out[$slug] = $section['label'];
            }
        }

        return $out;
    }
}

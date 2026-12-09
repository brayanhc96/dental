<?php

namespace Database\Seeders\Permissions;

use App\Enums\UserRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Protección de datos (Ley 29733 / ARCO), 2026-12-04. Mismos nombres y reparto que DentalPin `gdpr`:
 * - admin: todos.
 * - odontólogo: lee solicitudes, consentimientos, bitácora de supresión y retención.
 * - asistente: lee solicitudes y consentimientos.
 * - recepción: lee y registra solicitudes y consentimientos (atiende la mayoría de pedidos ARCO) y lee incidentes.
 * La referencia también da a «higienista» lectura de solicitudes; ese rol no existe aquí.
 * Ojo: como en la referencia, la supresión parcial va con gdpr.requests.write (recepción puede ejecutarla).
 * Solo AÑADE permisos; no quita ninguno.
 */
class DataProtectionPermissionsSeeder extends Seeder
{
    public const ALL = [
        'gdpr.requests.read', 'gdpr.requests.write',
        'gdpr.consents.read', 'gdpr.consents.write',
        'gdpr.retention.read', 'gdpr.retention.write',
        'gdpr.audit.read',
        'gdpr.breaches.read', 'gdpr.breaches.write',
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
        Role::findByName(UserRole::Dentist->value)->givePermissionTo(['gdpr.requests.read', 'gdpr.consents.read', 'gdpr.audit.read', 'gdpr.retention.read']);
        Role::findByName(UserRole::Assistant->value)->givePermissionTo(['gdpr.requests.read', 'gdpr.consents.read']);
        Role::findByName(UserRole::Receptionist->value)->givePermissionTo([
            'gdpr.requests.read', 'gdpr.requests.write', 'gdpr.consents.read', 'gdpr.consents.write', 'gdpr.breaches.read',
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}

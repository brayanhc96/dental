<?php

namespace Database\Seeders\Concerns;

use Spatie\Permission\PermissionRegistrar;

/**
 * Tras crear permisos con WithoutModelEvents (DatabaseSeeder) Spatie no invalida el
 * PermissionRegistrar; syncPermissions/findByName ven colección vacía en memoria.
 */
trait RefreshesSpatiePermissionCache
{
    protected function refreshSpatiePermissionCache(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}

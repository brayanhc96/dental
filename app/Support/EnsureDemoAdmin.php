<?php

namespace App\Support;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Schema;

/**
 * Garantiza el usuario admin de demo tras migrate sin seed (solo entorno local).
 */
final class EnsureDemoAdmin
{
    public static function runIfNeeded(): bool
    {
        if (! app()->environment('local')) {
            return false;
        }

        if (! Schema::hasTable('users')) {
            return false;
        }

        if (User::query()->withoutGlobalScopes()->exists()) {
            return false;
        }

        self::run();

        return true;
    }

    public static function run(): void
    {
        app(RolesAndPermissionsSeeder::class)->run();
    }
}

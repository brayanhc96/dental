<?php

namespace Database\Seeders;

use Database\Seeders\Permissions\BudgetPermissionsSeeder;
use Database\Seeders\Permissions\CashPermissionsSeeder;
use Database\Seeders\Permissions\PdfPermissionsSeeder;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Demo local: roles, permisos, admin, catálogos MINSA/CIE-10, servicios y horarios.
     * Sin WithoutModelEvents: Spatie necesita eventos o refresh manual del registrar de permisos.
     */
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            CashPermissionsSeeder::class,
            PdfPermissionsSeeder::class,
            BudgetPermissionsSeeder::class,
            ClinicScheduleSeeder::class,
            HolidaysSeeder::class,
            ServiceCatalogSeeder::class,
            CatalogoMinsaSeeder::class,
            Cie10Seeder::class,
        ]);

        if (app()->environment('local')) {
            $this->call(DemoSeeder::class);
        }
    }
}

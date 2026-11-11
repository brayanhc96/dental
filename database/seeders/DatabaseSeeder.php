<?php

namespace Database\Seeders;

use App\Models\User;
use Database\Seeders\Permissions\BudgetPermissionsSeeder;
use Database\Seeders\Permissions\CashPermissionsSeeder;
use Database\Seeders\Permissions\PdfPermissionsSeeder;
use Database\Seeders\Permissions\PrescriptionsPermissionsSeeder;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);
        $this->call(CashPermissionsSeeder::class);
        $this->call(PdfPermissionsSeeder::class);
        $this->call(BudgetPermissionsSeeder::class);
        $this->call(PrescriptionsPermissionsSeeder::class);
        $this->call(MedicationCatalogSeeder::class);
        $this->call(PrescriptionTemplateSeeder::class);

        User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);
    }
}

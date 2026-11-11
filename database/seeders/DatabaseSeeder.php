<?php

namespace Database\Seeders;

use App\Models\User;
use Database\Seeders\Permissions\BudgetPermissionsSeeder;
use Database\Seeders\Permissions\CashPermissionsSeeder;
use Database\Seeders\Permissions\PdfPermissionsSeeder;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);
        $this->call(CatalogoMinsaSeeder::class);
        $this->call(CashPermissionsSeeder::class);
        $this->call(PdfPermissionsSeeder::class);
        $this->call(BudgetPermissionsSeeder::class);

        User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        if (app()->environment('local')) {
            $this->call(DemoSeeder::class);
        }
    }
}

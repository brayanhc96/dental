<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\ClinicContext;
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
        ClinicContext::run(1, function (): void {
            $this->call([
                RolesAndPermissionsSeeder::class,
                Permissions\CashPermissionsSeeder::class,
            ]);

            User::factory()->create([
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);
        });
    }
}

<?php

namespace Database\Seeders;

use App\Support\Cie10Catalog;
use Illuminate\Database\Seeder;

class Cie10Seeder extends Seeder
{
    public function run(): void
    {
        Cie10Catalog::import(database_path('data/cie10.json'));
    }
}

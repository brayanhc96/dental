<?php

namespace App\Console\Commands;

use App\Support\Cie10Catalog;
use Illuminate\Console\Command;

class ImportCie10Command extends Command
{
    protected $signature = 'cie10:import {path : JSON con un arreglo codes}';

    protected $description = 'Importa o actualiza el catálogo CIE-10 desde un JSON';

    public function handle(): int
    {
        $path = (string) $this->argument('path');
        $count = Cie10Catalog::import($path);
        $this->info("CIE-10: {$count} códigos.");

        return self::SUCCESS;
    }
}

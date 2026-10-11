<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\EnsureDemoAdmin;
use Illuminate\Console\Command;

class EnsureDemoAdminCommand extends Command
{
    protected $signature = 'clinic:ensure-demo-admin';

    protected $description = 'Crea roles, permisos y admin demo (idempotente; solo recuperación local)';

    public function handle(): int
    {
        EnsureDemoAdmin::run();

        $admin = User::query()
            ->withoutGlobalScopes()
            ->where('email', 'admin@consultorio.test')
            ->first();

        if (! $admin instanceof User) {
            $this->error('No se pudo crear admin@consultorio.test (¿existe clinic_id=1?).');

            return self::FAILURE;
        }

        $this->info('Listo: admin@consultorio.test / password (solo demo local).');

        return self::SUCCESS;
    }
}

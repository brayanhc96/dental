<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class SecurityProductionSmokeCommand extends Command
{
    protected $signature = 'security:production-smoke';

    protected $description = 'Comprueba variables críticas antes o después de un deploy a producción';

    public function handle(): int
    {
        $errors = [];

        if (config('app.key') === '' || config('app.key') === null) {
            $errors[] = 'APP_KEY vacío.';
        }

        if (config('app.env') === 'production') {
            if (config('app.debug')) {
                $errors[] = 'APP_DEBUG debe ser false en producción.';
            }

            if (strtolower((string) config('logging.channels.stack.level', 'debug')) === 'debug') {
                $errors[] = 'LOG_LEVEL no debería ser debug en producción.';
            }

            $url = (string) config('app.url');

            if (str_starts_with($url, 'https://') && ! config('session.secure')) {
                $errors[] = 'SESSION_SECURE_COOKIE debe ser true cuando APP_URL usa https.';
            }
        }

        if ($errors !== []) {
            foreach ($errors as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $this->info('Smoke de seguridad: OK.');

        return self::SUCCESS;
    }
}

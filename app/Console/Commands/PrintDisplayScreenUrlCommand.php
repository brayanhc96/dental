<?php

namespace App\Console\Commands;

use App\Models\DisplayScreen;
use Illuminate\Console\Command;

class PrintDisplayScreenUrlCommand extends Command
{
    protected $signature = 'waiting-room:tv-url {code=sala-principal : Código URL de la pantalla}';

    protected $description = 'Muestra la URL de TV con token demo (solo pantalla sala-principal tras WaitingRoomDemoSeeder)';

    public function handle(): int
    {
        $code = (string) $this->argument('code');
        $screen = DisplayScreen::query()
            ->withoutGlobalScope('clinic')
            ->where('code', $code)
            ->where('is_active', true)
            ->first();

        if ($screen === null) {
            $this->error("No hay pantalla activa con código «{$code}».");
            $this->line('Crea una en Configuración → Sala de espera (TV) o ejecuta: php artisan db:seed --class=WaitingRoomDemoSeeder');

            return self::FAILURE;
        }

        $demoToken = 'demo-tv-token-seed-only-local';
        if (! $screen->tokenMatches($demoToken)) {
            $this->warn('El token demo no coincide con esta pantalla (probablemente regeneraste el token en admin).');
            $this->line('Opciones:');
            $this->line('  1) php artisan db:seed --class=WaitingRoomDemoSeeder   (restaura token demo en sala-principal)');
            $this->line('  2) En admin → Editar pantalla → Regenerar token y copia la URL que aparece.');

            return self::FAILURE;
        }

        $url = route('display.screen', ['code' => $screen->code, 'token' => $demoToken]);
        $this->info($url);

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Services\NotificationGateway;
use Illuminate\Console\Command;

class DispatchNotificationsCommand extends Command
{
    protected $signature = 'notifications:dispatch {--limit=50}';

    protected $description = 'Envía los correos en cola y reintenta los fallidos (con espera creciente).';

    public function handle(NotificationGateway $gateway): int
    {
        $count = $gateway->dispatchDue(max(1, (int) $this->option('limit')));
        $this->info("Correos procesados: {$count}");

        return self::SUCCESS;
    }
}

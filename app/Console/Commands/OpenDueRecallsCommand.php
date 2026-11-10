<?php

namespace App\Console\Commands;

use App\Jobs\OpenDueRecallsJob;
use App\Models\Clinic;
use Illuminate\Console\Command;

class OpenDueRecallsCommand extends Command
{
    protected $signature = 'recalls:open-due';

    protected $description = 'Abre recalls pendientes por vencimiento (cola database; no envía correo ni WhatsApp).';

    public function handle(): int
    {
        Clinic::query()->pluck('id')->each(function ($id): void {
            OpenDueRecallsJob::dispatch((int) $id);
        });

        return self::SUCCESS;
    }
}

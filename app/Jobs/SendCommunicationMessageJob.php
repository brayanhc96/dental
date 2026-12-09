<?php

namespace App\Jobs;

use App\Queue\Middleware\ApplyClinicContext;
use App\Services\NotificationGateway;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;

/** Envía un correo de la cola de salida (notificaciones). Los reintentos los maneja el gateway, no la cola. */
class SendCommunicationMessageJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public int $clinicId,
        public int $messageId,
    ) {}

    /**
     * @return list<class-string|object>
     */
    public function middleware(): array
    {
        return [new ApplyClinicContext];
    }

    public function handle(NotificationGateway $gateway): void
    {
        $gateway->dispatchOne($this->clinicId, $this->messageId);
    }
}

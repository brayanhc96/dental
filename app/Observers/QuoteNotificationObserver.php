<?php

namespace App\Observers;

use App\Enums\QuoteStatus;
use App\Models\Quote;
use App\Services\NotificationService;
use Throwable;

/** Correo al paciente cuando el presupuesto pasa a «Enviado» (cualquiera de las dos vías de envío). */
class QuoteNotificationObserver
{
    public function updated(Quote $quote): void
    {
        if (! $quote->wasChanged('status') || $quote->status !== QuoteStatus::Sent) {
            return;
        }

        try {
            app(NotificationService::class)->quoteSent($quote);
        } catch (Throwable $e) {
            report($e);
        }
    }
}

<?php

namespace App\Observers;

use App\Enums\NotificationEvent;
use App\Enums\RecallStatus;
use App\Models\Recall;
use App\Services\NotificationService;
use App\Support\ClinicClock;
use Throwable;

/**
 * Aviso de «control programado» solo para recalls con fecha futura (los que ya vencen los cubre
 * el comando notifications:send-reminders con «control vencido»; así no llegan dos correos juntos).
 */
class RecallNotificationObserver
{
    public function created(Recall $recall): void
    {
        if ($recall->status !== RecallStatus::Pending) {
            return;
        }

        if ($recall->due_month->toDateString() <= ClinicClock::today()->startOfMonth()->toDateString()) {
            return;
        }

        try {
            app(NotificationService::class)->recallEvent(NotificationEvent::RecallCreated, $recall);
        } catch (Throwable $e) {
            report($e);
        }
    }
}

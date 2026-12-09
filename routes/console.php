<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('recalls:open-due')->daily();

// Notificaciones por correo (2026-12-04): envío de la cola + recordatorio de citas.
Schedule::command('notifications:dispatch')->everyMinute()->withoutOverlapping();
Schedule::command('notifications:appointment-reminders')->everyFiveMinutes()->withoutOverlapping();

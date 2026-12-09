<?php

namespace App\Console\Commands;

use App\Services\NotificationTriggers;
use Illuminate\Console\Command;

class SendAppointmentRemindersCommand extends Command
{
    protected $signature = 'notifications:appointment-reminders';

    protected $description = 'Deja en cola el recordatorio por correo de las citas que empiezan dentro de las horas configuradas.';

    public function handle(NotificationTriggers $triggers): int
    {
        $count = $triggers->sweepAppointmentReminders();
        $this->info("Recordatorios registrados: {$count}");

        return self::SUCCESS;
    }
}

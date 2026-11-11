<?php

namespace App\Console\Commands;

use App\Models\Clinic;
use App\Services\NotificationService;
use App\Support\ClinicContext;
use Illuminate\Console\Command;

class SendNotificationRemindersCommand extends Command
{
    protected $signature = 'notifications:send-reminders';

    protected $description = 'Encola los correos de recordatorio de cita (24 h antes) y de control vencido; solo clínicas con notificaciones activas.';

    public function handle(NotificationService $notifications): int
    {
        $appointments = 0;
        $recalls = 0;

        foreach (Clinic::query()->pluck('id') as $clinicId) {
            ClinicContext::run((int) $clinicId, function () use ($notifications, &$appointments, &$recalls): void {
                $appointments += $notifications->sendAppointmentReminders();
                $recalls += $notifications->sendRecallDueNotices();
            });
        }

        $this->info("Recordatorios de cita: {$appointments}. Controles vencidos avisados: {$recalls}.");

        return self::SUCCESS;
    }
}

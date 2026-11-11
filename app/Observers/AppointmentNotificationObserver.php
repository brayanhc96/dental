<?php

namespace App\Observers;

use App\Enums\AppointmentStatus;
use App\Enums\NotificationEvent;
use App\Models\Appointment;
use App\Services\NotificationService;
use Throwable;

/**
 * Dispara el correo automático al crear, reprogramar o cancelar una cita.
 * Observa el modelo para cubrir todas las vías (agenda, portal, reserva en línea) sin tocar el servicio de citas.
 * Un fallo al notificar nunca debe romper la operación de la cita.
 */
class AppointmentNotificationObserver
{
    private const ACTIVE = [AppointmentStatus::Scheduled, AppointmentStatus::Confirmed];

    /** @var array<int, AppointmentStatus|null> */
    private array $previousStatus = [];

    public function created(Appointment $appointment): void
    {
        if (in_array($appointment->status, self::ACTIVE, true)) {
            $this->fire(NotificationEvent::AppointmentCreated, $appointment);
        }
    }

    public function updating(Appointment $appointment): void
    {
        $original = $appointment->getOriginal('status');

        $this->previousStatus[(int) $appointment->id] = $original instanceof AppointmentStatus
            ? $original
            : AppointmentStatus::tryFrom((string) $original);
    }

    public function updated(Appointment $appointment): void
    {
        $previous = $this->previousStatus[(int) $appointment->id] ?? null;
        unset($this->previousStatus[(int) $appointment->id]);

        if ($appointment->wasChanged('status')) {
            if ($appointment->status === AppointmentStatus::Cancelled) {
                $this->fire(NotificationEvent::AppointmentCancelled, $appointment);

                return;
            }

            // Solicitud en línea aprobada: recién ahí la cita existe para el paciente.
            if ($previous === AppointmentStatus::Requested && in_array($appointment->status, self::ACTIVE, true)) {
                $this->fire(NotificationEvent::AppointmentCreated, $appointment);

                return;
            }
        }

        if ($appointment->wasChanged('starts_at') && in_array($appointment->status, self::ACTIVE, true)) {
            $this->fire(NotificationEvent::AppointmentRescheduled, $appointment);
        }
    }

    private function fire(NotificationEvent $event, Appointment $appointment): void
    {
        try {
            app(NotificationService::class)->appointmentEvent($event, $appointment);
        } catch (Throwable $e) {
            report($e);
        }
    }
}

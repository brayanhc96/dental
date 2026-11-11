<?php

namespace App\Enums;

/** Eventos que disparan un correo automático al paciente (Brief H). */
enum NotificationEvent: string
{
    case AppointmentCreated = 'appointment_created';
    case AppointmentRescheduled = 'appointment_rescheduled';
    case AppointmentCancelled = 'appointment_cancelled';
    case AppointmentReminder = 'appointment_reminder';
    case QuoteSent = 'quote_sent';
    case RecallCreated = 'recall_created';
    case RecallDue = 'recall_due';

    public function label(): string
    {
        return match ($this) {
            self::AppointmentCreated => 'Cita creada',
            self::AppointmentRescheduled => 'Cita reprogramada',
            self::AppointmentCancelled => 'Cita cancelada',
            self::AppointmentReminder => 'Recordatorio 24 h antes',
            self::QuoteSent => 'Presupuesto emitido',
            self::RecallCreated => 'Control programado',
            self::RecallDue => 'Control vencido',
        };
    }

    /** Clave de MessageTemplate que da el texto del correo. */
    public function templateKey(): string
    {
        return $this->value;
    }

    public function subject(): string
    {
        return match ($this) {
            self::AppointmentCreated => 'Su cita está registrada',
            self::AppointmentRescheduled => 'Su cita fue reprogramada',
            self::AppointmentCancelled => 'Su cita fue cancelada',
            self::AppointmentReminder => 'Recordatorio de su cita de mañana',
            self::QuoteSent => 'Su presupuesto dental',
            self::RecallCreated => 'Su próximo control dental',
            self::RecallDue => 'Le toca su control dental',
        };
    }
}

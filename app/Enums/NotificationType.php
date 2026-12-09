<?php

namespace App\Enums;

/**
 * Tipos de aviso automático por correo (réplica DentalPin `notifications` + `recall_reminders`).
 * Textos propios; variables las mismas de MessageRenderer.
 */
enum NotificationType: string
{
    case AppointmentConfirmation = 'appointment_confirmation';
    case AppointmentReminder = 'appointment_reminder';
    case AppointmentCancelled = 'appointment_cancelled';
    case RecallReminder = 'recall_reminder';
    case Welcome = 'welcome';

    public function label(): string
    {
        return match ($this) {
            self::AppointmentConfirmation => 'Confirmación de cita',
            self::AppointmentReminder => 'Recordatorio de cita',
            self::AppointmentCancelled => 'Cita cancelada',
            self::RecallReminder => 'Aviso de control (recall)',
            self::Welcome => 'Bienvenida',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::AppointmentConfirmation => 'Se envía al agendar una cita.',
            self::AppointmentReminder => 'Se envía antes de la cita, según las horas indicadas.',
            self::AppointmentCancelled => 'Se envía cuando la cita se cancela.',
            self::RecallReminder => 'Se envía al crear un control pendiente para el paciente.',
            self::Welcome => 'Se envía al registrar un paciente nuevo.',
        };
    }

    /** Clave del MessageTemplate que, si existe, reemplaza el texto del correo. */
    public function templateKey(): string
    {
        return 'email_'.$this->value;
    }

    public function defaultSubject(): string
    {
        return match ($this) {
            self::AppointmentConfirmation => 'Su cita en {clinica} está agendada',
            self::AppointmentReminder => 'Recordatorio: su cita en {clinica}',
            self::AppointmentCancelled => 'Su cita en {clinica} fue cancelada',
            self::RecallReminder => 'Le toca su control en {clinica}',
            self::Welcome => 'Bienvenido(a) a {clinica}',
        };
    }

    public function defaultBody(): string
    {
        return match ($this) {
            self::AppointmentConfirmation => "Hola {paciente}:\n\nAgendamos su cita en {clinica} para el {cuando} con {doctor} ({servicio}).\n\nSi necesita cambiarla, comuníquese con nosotros.",
            self::AppointmentReminder => "Hola {paciente}:\n\nLe recordamos su cita en {clinica} el {cuando} con {doctor} ({servicio}).\n\nSi no puede asistir, avísenos con anticipación.",
            self::AppointmentCancelled => "Hola {paciente}:\n\nSu cita en {clinica} del {cuando} fue cancelada.\n\nSi desea reprogramarla, comuníquese con nosotros.",
            self::RecallReminder => "Hola {paciente}:\n\nEn {clinica} le corresponde su {servicio} en {cuando}.\n\nEscríbanos o llámenos para coordinar su cita.",
            self::Welcome => "Hola {paciente}:\n\nGracias por registrarse en {clinica}. Desde ahora le avisaremos por este medio de sus citas y controles.\n\nSi tiene alguna consulta, comuníquese con nosotros.",
        };
    }

    /**
     * Ajustes por defecto de la clínica (como DentalPin: todos activos y automáticos; recordatorio 24 h antes;
     * la bienvenida activa pero manual, sin envío automático).
     *
     * @return array{enabled: bool, auto_send: bool, hours_before?: int}
     */
    public function defaultSettings(): array
    {
        $base = ['enabled' => true, 'auto_send' => true];

        return match ($this) {
            self::AppointmentReminder => $base + ['hours_before' => 24],
            self::Welcome => ['enabled' => true, 'auto_send' => false],
            default => $base,
        };
    }
}

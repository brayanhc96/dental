<?php

namespace App\Enums;

/** Estado de un correo en la cola de salida (réplica DentalPin `communication_messages.status`). */
enum CommunicationStatus: string
{
    case Queued = 'queued';
    case Sending = 'sending';
    case Sent = 'sent';
    case Failed = 'failed';
    case Skipped = 'skipped';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'En cola',
            self::Sending => 'Enviando',
            self::Sent => 'Enviado',
            self::Failed => 'Fallido',
            self::Skipped => 'Omitido',
        };
    }

    /** Color del distintivo (x-badge-status). */
    public function color(): string
    {
        return match ($this) {
            self::Queued, self::Sending => 'info',
            self::Sent => 'ok',
            self::Failed => 'danger',
            self::Skipped => 'mute',
        };
    }

    /** Motivos de omisión y error conocidos, en español para el registro. */
    public static function reasonLabel(?string $reason): ?string
    {
        if ($reason === null || $reason === '') {
            return null;
        }

        if (str_starts_with($reason, 'patient_opted_out_of_')) {
            return 'El paciente no acepta este tipo de aviso';
        }

        return match ($reason) {
            'do_not_contact' => 'Paciente marcado «no contactar»',
            'disabled_at_clinic_level' => 'Tipo de aviso desactivado en la clínica',
            'manual_send_required' => 'La clínica lo envía a mano',
            'patient_opted_out' => 'El paciente no acepta correos',
            'no_viable_channel' => 'El paciente no tiene correo',
            'template_disabled' => 'Plantilla de correo desactivada',
            default => $reason,
        };
    }
}

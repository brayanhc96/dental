<?php

namespace App\Enums;

/**
 * Estado de una solicitud ARCO, como DentalPin: recibida → en trámite → atendida o rechazada.
 * El cambio es libre; volver a «recibida» borra la fecha de resolución.
 */
enum ArcoRequestStatus: string
{
    case Received = 'received';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Received => 'Recibida',
            self::InProgress => 'En trámite',
            self::Completed => 'Atendida',
            self::Rejected => 'Rechazada',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Received => 'info',
            self::InProgress => 'warn',
            self::Completed => 'ok',
            self::Rejected => 'mute',
        };
    }

    public function isResolved(): bool
    {
        return $this === self::Completed || $this === self::Rejected;
    }
}

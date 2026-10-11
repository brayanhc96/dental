<?php

namespace App\Enums;

enum QuoteStatus: string
{
    case Draft = 'draft';
    case Sent = 'sent';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Borrador',
            self::Sent => 'Enviado',
            self::Accepted => 'Aceptado',
            self::Rejected => 'Rechazado',
            self::Expired => 'Caducado',
            self::Cancelled => 'Cancelado',
        };
    }

    /** Un presupuesto editable solo mientras es borrador. */
    public function isOpen(): bool
    {
        return in_array($this, [self::Draft, self::Sent], true);
    }
}

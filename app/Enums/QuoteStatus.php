<?php

namespace App\Enums;

/**
 * Valor persistido en quotes.status (string, máx. 12).
 *
 * El aprobado que cobra caja es exactamente `accepted`.
 * `rejected` es el rechazo del presupuesto (F1-18).
 * `cancelled` queda del stub de caja por si un presupuesto se anula.
 */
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
            self::Accepted => 'Aprobado',
            self::Rejected => 'Rechazado',
            self::Expired => 'Caducado',
            self::Cancelled => 'Cancelado',
        };
    }

    /** Un presupuesto editable solo mientras es borrador o está enviado (plan de tratamiento, Oleada 3). */
    public function isOpen(): bool
    {
        return in_array($this, [self::Draft, self::Sent], true);
    }
}

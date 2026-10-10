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
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Borrador',
            self::Accepted => 'Aprobado',
            self::Rejected => 'Rechazado',
            self::Cancelled => 'Cancelado',
        };
    }
}

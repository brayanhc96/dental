<?php

namespace App\Enums;

/**
 * Valor persistido en quotes.status (string, máx. 12).
 *
 * Merge con caja (feat/cashier): el aprobado es exactamente `accepted`
 * (case Accepted). No usar `approved` ni `cancelled`.
 *
 * - draft: borrador
 * - accepted: aprobado
 * - rejected: rechazado
 */
enum QuoteStatus: string
{
    case Draft = 'draft';
    case Accepted = 'accepted';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Borrador',
            self::Accepted => 'Aprobado',
            self::Rejected => 'Rechazado',
        };
    }
}

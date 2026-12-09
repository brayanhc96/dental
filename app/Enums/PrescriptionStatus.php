<?php

namespace App\Enums;

/**
 * Ciclo de una receta, como DentalPin: borrador → emitida, o anulada. Emitida y anulada son finales
 * para la edición; una emitida solo puede anularse.
 */
enum PrescriptionStatus: string
{
    case Draft = 'draft';
    case Issued = 'issued';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Borrador',
            self::Issued => 'Emitida',
            self::Cancelled => 'Anulada',
        };
    }

    /** Clave de color para <x-badge-status>. */
    public function color(): string
    {
        return match ($this) {
            self::Draft => 'warn',
            self::Issued => 'ok',
            self::Cancelled => 'mute',
        };
    }
}

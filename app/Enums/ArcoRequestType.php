<?php

namespace App\Enums;

/**
 * Tipos de solicitud del titular. Los cinco de DentalPin `gdpr` (acceso, rectificación, supresión,
 * portabilidad, limitación) más Oposición, que la referencia no tiene y que la Ley 29733 (ARCO) sí exige.
 */
enum ArcoRequestType: string
{
    case Access = 'access';
    case Rectification = 'rectification';
    case Erasure = 'erasure';
    case Objection = 'objection';
    case Portability = 'portability';
    case Restrict = 'restrict';

    public function label(): string
    {
        return match ($this) {
            self::Access => 'Acceso',
            self::Rectification => 'Rectificación',
            self::Erasure => 'Cancelación (supresión)',
            self::Objection => 'Oposición',
            self::Portability => 'Portabilidad',
            self::Restrict => 'Limitación del tratamiento',
        };
    }

    /**
     * Días naturales para responder, contados desde la recepción. Se usan los 30 días de DentalPin para todos
     * los tipos. PENDIENTE DE CONFIRMAR con el reglamento vigente de la Ley 29733 (DS 016-2024-JUS):
     * si fija otros plazos por derecho, se cambian solo aquí.
     */
    public function deadlineDays(): int
    {
        return match ($this) {
            self::Access, self::Rectification, self::Erasure, self::Objection, self::Portability, self::Restrict => 30,
        };
    }
}

<?php

namespace App\Enums;

/** Estados de un prospecto (réplica DentalPin `leads`). */
enum LeadStatus: string
{
    case New = 'new';
    case Contacted = 'contacted';
    case Converted = 'converted';
    case Discarded = 'discarded';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Nuevo',
            self::Contacted => 'Contactado',
            self::Converted => 'Convertido',
            self::Discarded => 'Descartado',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::New => 'info',
            self::Contacted => 'warn',
            self::Converted => 'ok',
            self::Discarded => 'mute',
        };
    }
}

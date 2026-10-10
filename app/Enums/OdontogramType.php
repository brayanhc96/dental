<?php

namespace App\Enums;

enum OdontogramType: string
{
    case Initial = 'initial';
    case Evolution = 'evolution';
    case Final = 'final';

    public function label(): string
    {
        return match ($this) {
            self::Initial => 'Inicial',
            self::Evolution => 'Evolución',
            self::Final => 'Final',
        };
    }
}

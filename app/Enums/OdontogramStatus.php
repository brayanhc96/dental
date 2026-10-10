<?php

namespace App\Enums;

enum OdontogramStatus: string
{
    case Active = 'active';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Vigente',
            self::Closed => 'Cerrado',
        };
    }
}

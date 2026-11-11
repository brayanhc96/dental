<?php

namespace App\Enums;

enum PeriodontogramStatus: string
{
    case Draft = 'draft';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Borrador',
            self::Closed => 'Cerrado',
        };
    }
}

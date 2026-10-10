<?php

namespace App\Enums;

enum FindingCondition: string
{
    case Good = 'good';
    case Bad = 'bad';

    public function label(): string
    {
        return match ($this) {
            self::Good => 'Buen estado',
            self::Bad => 'Mal estado',
        };
    }
}

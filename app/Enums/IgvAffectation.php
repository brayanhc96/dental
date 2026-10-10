<?php

namespace App\Enums;

enum IgvAffectation: string
{
    case Gravado = '10';
    case Exonerado = '20';
    case Inafecto = '30';

    public function label(): string
    {
        return match ($this) {
            self::Gravado => 'Gravado (10)',
            self::Exonerado => 'Exonerado (20)',
            self::Inafecto => 'Inafecto (30)',
        };
    }
}

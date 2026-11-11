<?php

namespace App\Enums;

enum AllergySeverity: string
{
    case Unspecified = 'unspecified';
    case Mild = 'mild';
    case Moderate = 'moderate';
    case Severe = 'severe';

    public function label(): string
    {
        return match ($this) {
            self::Unspecified => 'Sin especificar',
            self::Mild => 'Leve',
            self::Moderate => 'Moderada',
            self::Severe => 'Grave',
        };
    }
}

<?php

namespace App\Enums;

enum Dentition: string
{
    case Adult = 'adult';
    case Child = 'child';
    case Mixed = 'mixed';

    public function label(): string
    {
        return match ($this) {
            self::Adult => 'Permanente',
            self::Child => 'Decidua',
            self::Mixed => 'Mixta',
        };
    }

    public function accepts(int $tooth): bool
    {
        $adult = ($tooth >= 11 && $tooth <= 18)
            || ($tooth >= 21 && $tooth <= 28)
            || ($tooth >= 31 && $tooth <= 38)
            || ($tooth >= 41 && $tooth <= 48);
        $child = ($tooth >= 51 && $tooth <= 55)
            || ($tooth >= 61 && $tooth <= 65)
            || ($tooth >= 71 && $tooth <= 75)
            || ($tooth >= 81 && $tooth <= 85);

        return match ($this) {
            self::Adult => $adult,
            self::Child => $child,
            self::Mixed => $adult || $child,
        };
    }
}

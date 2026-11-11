<?php

namespace App\Enums;

/** Pronóstico individual de la pieza (McGuire). */
enum PerioPrognosis: string
{
    case Good = 'good';
    case Fair = 'fair';
    case Poor = 'poor';
    case Hopeless = 'hopeless';

    public function label(): string
    {
        return match ($this) {
            self::Good => 'Bueno',
            self::Fair => 'Reservado',
            self::Poor => 'Malo',
            self::Hopeless => 'Sin esperanza',
        };
    }
}

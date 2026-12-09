<?php

namespace App\Enums;

/** Pronóstico individual de la pieza (escala de 4 niveles, igual que DentalPin). */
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
            self::Fair => 'Medio',
            self::Poor => 'Dudoso',
            self::Hopeless => 'Sin esperanza',
        };
    }

    /** Sigla corta para la celda de la tabla. */
    public function glyph(): string
    {
        return match ($this) {
            self::Good => 'B',
            self::Fair => 'M',
            self::Poor => 'D',
            self::Hopeless => '✕',
        };
    }
}

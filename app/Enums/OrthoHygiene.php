<?php

namespace App\Enums;

/** Higiene observada en un control de ortodoncia. */
enum OrthoHygiene: string
{
    case Good = 'good';
    case Fair = 'fair';
    case Poor = 'poor';

    public function label(): string
    {
        return match ($this) {
            self::Good => 'Buena',
            self::Fair => 'Regular',
            self::Poor => 'Deficiente',
        };
    }

    /** Punto de color con tokens de estado (siempre acompañado del texto). */
    public function dotClass(): string
    {
        return match ($this) {
            self::Good => 'bg-ok',
            self::Fair => 'bg-warn',
            self::Poor => 'bg-danger',
        };
    }
}

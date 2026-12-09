<?php

namespace App\Enums;

/**
 * Formas farmacéuticas del catálogo (lista cerrada de DentalPin: la receta las imprime tal cual).
 */
enum MedicationForm: string
{
    case Tablet = 'tablet';
    case Capsule = 'capsule';
    case Syrup = 'syrup';
    case Suspension = 'suspension';
    case Injection = 'injection';
    case Topical = 'topical';
    case Drops = 'drops';
    case Spray = 'spray';
    case Mouthwash = 'mouthwash';
    case Gel = 'gel';
    case Cream = 'cream';
    case Paste = 'paste';
    case Varnish = 'varnish';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Tablet => 'Tableta',
            self::Capsule => 'Cápsula',
            self::Syrup => 'Jarabe',
            self::Suspension => 'Suspensión',
            self::Injection => 'Inyectable',
            self::Topical => 'Tópico',
            self::Drops => 'Gotas',
            self::Spray => 'Spray',
            self::Mouthwash => 'Colutorio',
            self::Gel => 'Gel',
            self::Cream => 'Crema',
            self::Paste => 'Pasta',
            self::Varnish => 'Barniz',
            self::Other => 'Otro',
        };
    }
}

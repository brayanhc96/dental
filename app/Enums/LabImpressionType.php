<?php

namespace App\Enums;

enum LabImpressionType: string
{
    case Alginate = 'alginate';
    case PvsSilicone = 'pvs_silicone';
    case DigitalScan = 'digital_scan';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Alginate => 'Alginato',
            self::PvsSilicone => 'Silicona PVS',
            self::DigitalScan => 'Escaneo digital',
            self::Other => 'Otro',
        };
    }
}

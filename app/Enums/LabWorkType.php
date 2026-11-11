<?php

namespace App\Enums;

enum LabWorkType: string
{
    case Crown = 'crown';
    case Bridge = 'bridge';
    case Denture = 'denture';
    case Splint = 'splint';
    case Implant = 'implant';
    case Veneer = 'veneer';
    case Orthodontic = 'orthodontic';
    case Repair = 'repair';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Crown => 'Corona',
            self::Bridge => 'Puente',
            self::Denture => 'Prótesis',
            self::Splint => 'Férula',
            self::Implant => 'Implante protésico',
            self::Veneer => 'Carilla',
            self::Orthodontic => 'Ortodoncia',
            self::Repair => 'Reparación',
            self::Other => 'Otro',
        };
    }
}

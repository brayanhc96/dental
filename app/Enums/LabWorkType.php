<?php

namespace App\Enums;

/** Tipo de trabajo que se encarga al laboratorio (catálogo de DentalPin). */
enum LabWorkType: string
{
    case Crown = 'crown';
    case Bridge = 'bridge';
    case Denture = 'denture';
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
            self::Denture => 'Prótesis removible',
            self::Implant => 'Prótesis sobre implante',
            self::Veneer => 'Carilla',
            self::Orthodontic => 'Aparato de ortodoncia',
            self::Repair => 'Reparación',
            self::Other => 'Otro',
        };
    }
}

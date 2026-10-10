<?php

namespace App\Enums;

enum ChargeMode: string
{
    case PerTooth = 'per_tooth';
    case PerService = 'per_service';
    case PerUnit = 'per_unit';

    public function label(): string
    {
        return match ($this) {
            self::PerTooth => 'Por pieza',
            self::PerService => 'Por servicio',
            self::PerUnit => 'Por unidad',
        };
    }
}

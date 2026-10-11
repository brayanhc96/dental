<?php

namespace App\Enums;

enum MessageTemplateCategory: string
{
    case Recordatorio = 'recordatorio';
    case Seguimiento = 'seguimiento';
    case Reactivacion = 'reactivacion';
    case Cobro = 'cobro';

    public function label(): string
    {
        return match ($this) {
            self::Recordatorio => 'Recordatorio de cita',
            self::Seguimiento => 'Seguimiento y controles',
            self::Reactivacion => 'Reactivación',
            self::Cobro => 'Cobro',
        };
    }
}

<?php

namespace App\Enums;

enum Sex: string
{
    case Female = 'female';
    case Male = 'male';
    case Other = 'other';
    case Unknown = 'unknown';

    public function label(): string
    {
        return match ($this) {
            self::Female => 'Femenino',
            self::Male => 'Masculino',
            self::Other => 'Otro',
            self::Unknown => 'No indicado',
        };
    }
}

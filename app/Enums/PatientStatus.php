<?php

namespace App\Enums;

enum PatientStatus: string
{
    case Active = 'active';
    case Prospect = 'prospect';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Activo',
            self::Prospect => 'Prospecto',
            self::Archived => 'Archivado',
        };
    }
}

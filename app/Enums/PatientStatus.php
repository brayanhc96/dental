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

    public function color(): string
    {
        return match ($this) {
            self::Active => 'ok',
            self::Prospect => 'warn',
            self::Archived => 'mute',
        };
    }
}

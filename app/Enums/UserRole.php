<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case Dentist = 'dentist';
    case Receptionist = 'receptionist';
    case Assistant = 'assistant';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrador(a)',
            self::Dentist => 'Odontólogo(a)',
            self::Receptionist => 'Recepción',
            self::Assistant => 'Asistente dental',
        };
    }
}

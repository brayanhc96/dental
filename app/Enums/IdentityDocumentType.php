<?php

namespace App\Enums;

enum IdentityDocumentType: string
{
    case Dni = 'dni';
    case Ce = 'ce';
    case Passport = 'passport';
    case None = 'none';

    public function label(): string
    {
        return match ($this) {
            self::Dni => 'DNI',
            self::Ce => 'Carné de extranjería',
            self::Passport => 'Pasaporte',
            self::None => 'Sin documento',
        };
    }

    public function sunatCode(): ?string
    {
        return match ($this) {
            self::Dni => '1',
            self::Ce => '4',
            self::Passport => '7',
            self::None => null,
        };
    }
}

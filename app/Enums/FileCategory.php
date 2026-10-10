<?php

namespace App\Enums;

enum FileCategory: string
{
    case Photo = 'photo';
    case Radiograph = 'radiograph';
    case Document = 'document';
    case Consent = 'consent';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Photo => 'Foto',
            self::Radiograph => 'Radiografía',
            self::Document => 'Documento',
            self::Consent => 'Consentimiento',
            self::Other => 'Otro',
        };
    }
}

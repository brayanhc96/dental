<?php

namespace App\Enums;

enum FileCategory: string
{
    case PhotoIntraoral = 'photo_intraoral';
    case PhotoExtraoral = 'photo_extraoral';
    case RadiographPeriapical = 'radiograph_periapical';
    case RadiographPanoramic = 'radiograph_panoramic';
    case Document = 'document';
    case Consent = 'consent';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::PhotoIntraoral => 'Foto intraoral',
            self::PhotoExtraoral => 'Foto extraoral',
            self::RadiographPeriapical => 'Radiografía periapical',
            self::RadiographPanoramic => 'Radiografía panorámica',
            self::Document => 'Documento',
            self::Consent => 'Consentimiento',
            self::Other => 'Otro',
        };
    }

    public function isImageKind(): bool
    {
        return match ($this) {
            self::PhotoIntraoral, self::PhotoExtraoral, self::RadiographPeriapical, self::RadiographPanoramic => true,
            default => false,
        };
    }
}

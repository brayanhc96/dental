<?php

namespace App\Enums;

enum DocumentKind: string
{
    case Prescription = 'prescription';
    case Consent = 'consent';

    public function label(): string
    {
        return match ($this) {
            self::Prescription => 'Receta',
            self::Consent => 'Consentimiento informado',
        };
    }

    public function permission(): string
    {
        return match ($this) {
            self::Prescription => 'prescriptions.issue',
            self::Consent => 'documents.issue',
        };
    }

    public function filenamePrefix(): string
    {
        return match ($this) {
            self::Prescription => 'receta',
            self::Consent => 'consentimiento',
        };
    }
}

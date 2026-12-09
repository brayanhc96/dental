<?php

namespace App\Enums;

/** Tipo administrativo de un documento del paciente (réplica DentalPin `media` document_type). */
enum MediaDocumentType: string
{
    case Consent = 'consent';
    case IdScan = 'id_scan';
    case Insurance = 'insurance';
    case Report = 'report';
    case Referral = 'referral';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Consent => 'Consentimiento',
            self::IdScan => 'Documento de identidad',
            self::Insurance => 'Seguro',
            self::Report => 'Informe',
            self::Referral => 'Interconsulta / derivación',
            self::Other => 'Otro',
        };
    }

    /** Categoría de archivo existente que corresponde a este tipo (no cambia FileCategory). */
    public function fileCategory(): FileCategory
    {
        return match ($this) {
            self::Consent => FileCategory::Consent,
            self::Other => FileCategory::Other,
            default => FileCategory::Document,
        };
    }
}

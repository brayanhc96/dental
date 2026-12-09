<?php

namespace App\Enums;

/**
 * Estado regulatorio de un incidente de seguridad (DentalPin `gdpr`): en evaluación, comunicado a la
 * autoridad (en Perú, la ANPD), no comunicable o resuelto.
 */
enum DataBreachStatus: string
{
    case UnderReview = 'under_review';
    case Reported = 'reported';
    case NotReportable = 'not_reportable';
    case Resolved = 'resolved';

    public function label(): string
    {
        return match ($this) {
            self::UnderReview => 'En evaluación',
            self::Reported => 'Comunicado a la autoridad',
            self::NotReportable => 'No requiere comunicación',
            self::Resolved => 'Resuelto',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::UnderReview => 'warn',
            self::Reported => 'info',
            self::NotReportable => 'mute',
            self::Resolved => 'ok',
        };
    }
}

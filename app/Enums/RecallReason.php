<?php

namespace App\Enums;

enum RecallReason: string
{
    case Hygiene = 'hygiene';
    case Checkup = 'checkup';
    case OrthoReview = 'ortho_review';
    case ImplantReview = 'implant_review';
    case PostOp = 'post_op';
    case TreatmentFollowup = 'treatment_followup';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Hygiene => 'Higiene',
            self::Checkup => 'Control',
            self::OrthoReview => 'Ortodoncia',
            self::ImplantReview => 'Implante',
            self::PostOp => 'Postoperatorio',
            self::TreatmentFollowup => 'Seguimiento de tratamiento',
            self::Other => 'Otro',
        };
    }
}

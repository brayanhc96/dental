<?php

namespace App\Enums;

enum ClinicalNoteKind: string
{
    case Evolution = 'evolution';
    case Diagnosis = 'diagnosis';
    case Plan = 'plan';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Evolution => 'Evolución',
            self::Diagnosis => 'Diagnóstico',
            self::Plan => 'Plan',
            self::Admin => 'Administrativa',
        };
    }
}

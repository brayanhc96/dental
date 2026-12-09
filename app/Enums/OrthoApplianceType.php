<?php

namespace App\Enums;

/** Aparato de un caso de ortodoncia (mismos seis tipos que DentalPin). */
enum OrthoApplianceType: string
{
    case BracketsMetal = 'brackets_metal';
    case BracketsEsthetic = 'brackets_esthetic';
    case SelfLigating = 'self_ligating';
    case Aligners = 'aligners';
    case Functional = 'functional';
    case Retention = 'retention';

    public function label(): string
    {
        return match ($this) {
            self::BracketsMetal => 'Brackets metálicos',
            self::BracketsEsthetic => 'Brackets estéticos',
            self::SelfLigating => 'Autoligado',
            self::Aligners => 'Alineadores',
            self::Functional => 'Funcional',
            self::Retention => 'Retención',
        };
    }
}

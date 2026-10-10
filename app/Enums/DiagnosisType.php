<?php

namespace App\Enums;

enum DiagnosisType: string
{
    case Presumptive = 'presumptive';
    case Definitive = 'definitive';
    case Repeat = 'repeat';

    public function label(): string
    {
        return match ($this) {
            self::Presumptive => 'Presuntivo',
            self::Definitive => 'Definitivo',
            self::Repeat => 'Repetido',
        };
    }
}

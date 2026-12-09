<?php

namespace App\Enums;

/** Tipo de cuenta de tesorería: caja física o cuenta bancaria. */
enum TreasuryAccountKind: string
{
    case Cash = 'cash';
    case Bank = 'bank';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Efectivo',
            self::Bank => 'Banco',
        };
    }
}

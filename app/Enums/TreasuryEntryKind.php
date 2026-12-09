<?php

namespace App\Enums;

/**
 * Tipo de movimiento de tesorería. El monto siempre es positivo; el signo lo da el tipo.
 * `opening` existe por paridad con la referencia, pero el saldo inicial vive en la cuenta.
 */
enum TreasuryEntryKind: string
{
    case TransferOut = 'transfer_out';
    case TransferIn = 'transfer_in';
    case CorrectionIn = 'correction_in';
    case CorrectionOut = 'correction_out';
    case Opening = 'opening';

    public function label(): string
    {
        return match ($this) {
            self::TransferOut => 'Salida por transferencia',
            self::TransferIn => 'Entrada por transferencia',
            self::CorrectionIn => 'Corrección de entrada',
            self::CorrectionOut => 'Corrección de salida',
            self::Opening => 'Apertura',
        };
    }

    public function isOutflow(): bool
    {
        return in_array($this, [self::TransferOut, self::CorrectionOut], true);
    }

    /** @return list<string> */
    public static function outflowValues(): array
    {
        return array_values(array_map(
            fn (self $kind) => $kind->value,
            array_filter(self::cases(), fn (self $kind) => $kind->isOutflow()),
        ));
    }
}

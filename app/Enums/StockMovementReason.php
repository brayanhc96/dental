<?php

namespace App\Enums;

/** Motivo de un movimiento de stock. `initial` y `correction` los pone el sistema. */
enum StockMovementReason: string
{
    case Initial = 'initial';
    case Restock = 'restock';
    case Consumption = 'consumption';
    case Adjustment = 'adjustment';
    case Correction = 'correction';
    // Entrada por recepción de una orden de compra (módulo purchase_orders, 2026-12-04). La pone el sistema.
    case PurchaseReceipt = 'purchase_receipt';

    public function label(): string
    {
        return match ($this) {
            self::Initial => 'Apertura',
            self::Restock => 'Reposición (entrada)',
            self::Consumption => 'Consumo (salida)',
            self::Adjustment => 'Ajuste',
            self::Correction => 'Corrección',
            self::PurchaseReceipt => 'Recepción de compra',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Initial, self::Restock, self::PurchaseReceipt => 'ok',
            self::Consumption => 'warn',
            self::Adjustment, self::Correction => 'info',
        };
    }

    /**
     * Motivos que el usuario elige al ajustar a mano.
     *
     * @return list<self>
     */
    public static function manual(): array
    {
        return [self::Restock, self::Consumption, self::Adjustment, self::Correction];
    }
}

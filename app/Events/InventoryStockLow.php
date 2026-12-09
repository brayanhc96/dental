<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Un artículo cruzó de «stock suficiente» a «stock bajo» (stock ≤ mínimo). Se emite una sola vez por cruce,
 * para que un módulo de avisos pueda engancharse sin tocar inventario.
 */
final class InventoryStockLow
{
    use Dispatchable;

    public function __construct(
        public readonly int $clinicId,
        public readonly int $itemId,
        public readonly string $name,
        public readonly string $stockQuantity,
        public readonly string $minQuantity,
    ) {}
}

<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Models\Concerns\BelongsToClinic;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un artículo de inventario dentro de una orden: cantidad pedida, recibida (solo buenas) y precio copiado.
 *
 * @property int $id
 * @property int $purchase_order_id
 * @property int $inventory_item_id
 * @property string $quantity_ordered
 * @property string $quantity_received
 * @property Money|null $unit_price
 * @property InventoryItem $item
 */
class PurchaseOrderLine extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id', 'clinic_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity_ordered' => 'decimal:2',
            'quantity_received' => 'decimal:2',
            'unit_price' => MoneyCast::class,
        ];
    }

    /** @return BelongsTo<PurchaseOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    /** @return BelongsTo<InventoryItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }

    /** Cantidad que falta recibir (buenas). */
    public function pending(): string
    {
        return (string) BigDecimal::of((string) $this->quantity_ordered)
            ->minus((string) $this->quantity_received)->toScale(2);
    }

    public function isFulfilled(): bool
    {
        return BigDecimal::of((string) $this->quantity_received)->isGreaterThanOrEqualTo((string) $this->quantity_ordered);
    }

    public function lineTotal(): Money
    {
        return ($this->unit_price ?? Money::zero())->multipliedBy((string) $this->quantity_ordered);
    }
}

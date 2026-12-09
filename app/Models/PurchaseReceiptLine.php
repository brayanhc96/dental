<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cantidad recibida de una línea en una entrega, con su calidad: `good` (suma stock) o `rejected`
 * (queda registrada, no toca el inventario y la línea sigue abierta para la reposición del proveedor).
 *
 * @property string $quantity_received
 * @property string $quality
 * @property PurchaseOrderLine $orderLine
 */
class PurchaseReceiptLine extends Model
{
    use BelongsToClinic;

    public const QUALITY_GOOD = 'good';

    public const QUALITY_REJECTED = 'rejected';

    public $timestamps = false;

    protected $guarded = ['id', 'clinic_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity_received' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<PurchaseOrderLine, $this> */
    public function orderLine(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderLine::class, 'purchase_order_line_id');
    }

    public function qualityLabel(): string
    {
        return $this->quality === self::QUALITY_GOOD ? 'Buenas' : 'Rechazadas';
    }
}

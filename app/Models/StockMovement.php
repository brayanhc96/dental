<?php

namespace App\Models;

use App\Enums\StockMovementReason;
use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Fila del libro de movimientos de stock: una por cambio de cantidad, nunca se edita.
 * `delta` negativo = salida. `reference_*` apunta al objeto que la originó (p. ej. ítem del plan hecho).
 *
 * @property StockMovementReason $reason
 * @property string $delta
 * @property Carbon|null $created_at
 */
class StockMovement extends Model
{
    use BelongsToClinic;

    public const UPDATED_AT = null;

    public const REFERENCE_TREATMENT = 'treatment_plan_item';

    protected $guarded = ['id', 'clinic_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reason' => StockMovementReason::class,
            'delta' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<InventoryItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

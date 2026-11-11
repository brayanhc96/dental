<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Models\Concerns\BelongsToClinic;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property Money $cost
 * @property string $stock
 * @property string $min_stock
 */
class InventoryItem extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id', 'clinic_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'stock' => 'decimal:3',
            'min_stock' => 'decimal:3',
            'cost' => MoneyCast::class,
            'is_active' => 'boolean',
        ];
    }

    /** Stock bajo: activo, con mínimo definido y stock igual o menor al mínimo. */
    public function scopeLowStock(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where('min_stock', '>', 0)
            ->whereColumn('stock', '<=', 'min_stock');
    }

    public function isLow(): bool
    {
        $min = BigDecimal::of((string) $this->min_stock);

        return $this->is_active && $min->isGreaterThan(0)
            && BigDecimal::of((string) $this->stock)->isLessThanOrEqualTo($min);
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return HasMany<InventoryMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class);
    }
}

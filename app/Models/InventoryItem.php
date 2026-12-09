<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\InventoryCategory;
use App\Models\Concerns\BelongsToClinic;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Artículo que la clínica mantiene en stock. Con historial no se borra: se desactiva.
 *
 * @property InventoryCategory $category
 * @property string $stock_quantity
 * @property string $min_quantity
 * @property Money|null $unit_cost
 * @property bool $is_active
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
            'category' => InventoryCategory::class,
            'stock_quantity' => 'decimal:2',
            'min_quantity' => 'decimal:2',
            'unit_cost' => MoneyCast::class,
            'is_active' => 'boolean',
        ];
    }

    /** Stock bajo: el stock actual llegó al mínimo (≤). */
    public function isLowStock(): bool
    {
        return BigDecimal::of((string) $this->stock_quantity)->isLessThanOrEqualTo((string) $this->min_quantity);
    }

    /** @param  Builder<InventoryItem>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** @param  Builder<InventoryItem>  $query */
    public function scopeLowStock(Builder $query): void
    {
        $query->whereColumn('stock_quantity', '<=', 'min_quantity');
    }

    /** @return HasMany<StockMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

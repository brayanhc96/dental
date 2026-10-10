<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Models\Concerns\BelongsToClinic;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property Money $unit_price
 * @property Money $discount_amount
 * @property Money $line_total
 * @property int $quantity
 */
class QuoteItem extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tooth' => 'integer',
            'quantity' => 'integer',
            'unit_price' => MoneyCast::class,
            'discount_amount' => MoneyCast::class,
            'line_total' => MoneyCast::class,
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Quote, $this>
     */
    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    /**
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * @return BelongsTo<OdontogramFinding, $this>
     */
    public function finding(): BelongsTo
    {
        return $this->belongsTo(OdontogramFinding::class, 'odontogram_finding_id');
    }

    public function lineSubtotal(): Money
    {
        return Money::of($this->unit_price)->multipliedBy((string) $this->quantity);
    }
}

<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\QuoteStatus;
use App\Models\Concerns\BelongsToClinic;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Presupuesto. status usa App\Enums\QuoteStatus: draft | accepted | rejected.
 * El aprobado que cobra caja es `accepted`.
 *
 * @property QuoteStatus $status
 * @property Money $total
 * @property Money $discount_total
 * @property Money $paid_total
 */
class Quote extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => QuoteStatus::class,
            'total' => MoneyCast::class,
            'discount_total' => MoneyCast::class,
            'paid_total' => MoneyCast::class,
            'accepted_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Patient, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /**
     * @return BelongsTo<Odontogram, $this>
     */
    public function odontogram(): BelongsTo
    {
        return $this->belongsTo(Odontogram::class);
    }

    /**
     * @return HasMany<QuoteItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(QuoteItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function balanceDue(): Money
    {
        return Money::of($this->total)->minus($this->paid_total);
    }

    public function isDraft(): bool
    {
        return $this->status === QuoteStatus::Draft;
    }

    public function isAccepted(): bool
    {
        return $this->status === QuoteStatus::Accepted;
    }
}

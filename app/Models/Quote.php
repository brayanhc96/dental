<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\QuoteStatus;
use App\Models\Concerns\BelongsToClinic;
use App\Support\Money;
use Database\Factories\QuoteFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property QuoteStatus $status
 * @property Money $total
 * @property Money $discount_total
 * @property Money $paid_total
 */
class Quote extends Model
{
    /** @use HasFactory<QuoteFactory> */
    use BelongsToClinic, HasFactory;

    protected $guarded = ['id', 'clinic_id'];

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
     * @return HasMany<PaymentAllocation, $this>
     */
    public function paymentAllocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function balanceDue(): Money
    {
        return Money::of($this->total)->minus($this->paid_total);
    }

    public function isAccepted(): bool
    {
        return $this->status === QuoteStatus::Accepted;
    }
}

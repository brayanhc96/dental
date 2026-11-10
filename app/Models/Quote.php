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
use Illuminate\Support\Carbon;

/**
 * Presupuesto. status: draft | accepted | rejected | cancelled.
 * El aprobado que cobra caja es `accepted`.
 *
 * @property QuoteStatus $status
 * @property Money $total
 * @property Money $discount_total
 * @property Money $paid_total
 * @property Carbon|null $sent_at
 * @property Carbon|null $expires_at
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
            'sent_at' => 'datetime',
            'expires_at' => 'datetime',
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

    /**
     * @return HasMany<PaymentAllocation, $this>
     */
    public function paymentAllocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    /**
     * @return BelongsTo<TreatmentPlan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(TreatmentPlan::class, 'plan_id');
    }

    /**
     * @return BelongsTo<Quote, $this>
     */
    public function parentQuote(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_quote_id');
    }

    /**
     * @return HasMany<QuoteSignature, $this>
     */
    public function signatures(): HasMany
    {
        return $this->hasMany(QuoteSignature::class);
    }

    public function isSent(): bool
    {
        return $this->status === QuoteStatus::Sent;
    }

    public function documentHash(): string
    {
        return hash('sha256', $this->number.'|'.$this->version.'|'.(string) $this->total);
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

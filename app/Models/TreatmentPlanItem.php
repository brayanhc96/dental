<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\TreatmentItemStatus;
use App\Models\Concerns\BelongsToClinic;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property TreatmentItemStatus $status
 * @property Money $unit_price
 * @property Money $discount
 */
class TreatmentPlanItem extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id', 'clinic_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TreatmentItemStatus::class,
            'quantity' => 'decimal:2',
            'unit_price' => MoneyCast::class,
            'discount' => MoneyCast::class,
        ];
    }

    /**
     * @return BelongsTo<TreatmentPlan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(TreatmentPlan::class, 'plan_id');
    }

    /**
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}

<?php

namespace App\Models;

use App\Enums\ChargeMode;
use App\Enums\IgvAffectation;
use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property ChargeMode $charge_mode
 * @property IgvAffectation $igv_affectation
 */
class Service extends Model
{
    use BelongsToClinic;
    use SoftDeletes;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'charge_mode' => ChargeMode::class,
            'igv_affectation' => IgvAffectation::class,
            'default_duration_min' => 'integer',
            'is_bookable_online' => 'boolean',
            'show_price_online' => 'boolean',
            'recall_months' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<ServiceCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'category_id');
    }

    /**
     * @return HasMany<ServicePrice, $this>
     */
    public function prices(): HasMany
    {
        return $this->hasMany(ServicePrice::class);
    }
}

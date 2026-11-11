<?php

namespace App\Models;

use App\Enums\ExternalContactType;
use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property ExternalContactType $contact_type
 */
class ExternalContact extends Model
{
    use BelongsToClinic;
    use HasFactory;

    protected $guarded = ['id', 'clinic_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'contact_type' => ExternalContactType::class,
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<LabOrder, $this> */
    public function labOrders(): HasMany
    {
        return $this->hasMany(LabOrder::class);
    }
}

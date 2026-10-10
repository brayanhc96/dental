<?php

namespace App\Models;

use App\Enums\Dentition;
use App\Enums\OdontogramStatus;
use App\Enums\OdontogramType;
use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property OdontogramStatus $status
 * @property OdontogramType $type
 * @property Dentition $dentition
 * @property int $version
 * @property int $patient_id
 */
class Odontogram extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'type' => OdontogramType::class,
            'status' => OdontogramStatus::class,
            'dentition' => Dentition::class,
            'recorded_on' => 'date',
            'closed_at' => 'datetime',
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
     * @return HasMany<OdontogramFinding, $this>
     */
    public function findings(): HasMany
    {
        return $this->hasMany(OdontogramFinding::class);
    }
}

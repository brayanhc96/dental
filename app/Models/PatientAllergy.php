<?php

namespace App\Models;

use App\Enums\AllergySeverity;
use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property AllergySeverity $severity
 */
class PatientAllergy extends Model
{
    use BelongsToClinic, SoftDeletes;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['severity' => AllergySeverity::class];
    }

    /** Texto para banners: "Penicilina" o "Penicilina (grave)". */
    public function alertLabel(): string
    {
        return $this->severity === AllergySeverity::Unspecified
            ? (string) $this->agent
            : $this->agent.' ('.mb_strtolower($this->severity->label()).')';
    }

    /**
     * @return BelongsTo<Patient, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}

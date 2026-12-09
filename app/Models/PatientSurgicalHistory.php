<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClinic;
use App\Support\PatientsClinical\ClinicalCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cirugía o procedimiento previo (N:1). Se archiva, no se borra.
 * Réplica de DentalPin `patients_clinical`.
 */
class PatientSurgicalHistory extends Model
{
    use BelongsToClinic;

    protected $table = 'patient_surgical_histories';

    protected $guarded = ['id', 'clinic_id', 'patient_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'surgery_date' => 'date',
        ];
    }

    /**
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', ClinicalCatalog::STATUS_ACTIVE);
    }

    /**
     * @return BelongsTo<Patient, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}

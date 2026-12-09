<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClinic;
use App\Support\PatientsClinical\ClinicalCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Alergia del paciente (N:1). Nunca se borra: se archiva con `status`.
 * Réplica de DentalPin `patients_clinical`.
 */
class PatientAllergy extends Model
{
    use BelongsToClinic;

    protected $table = 'patient_allergies';

    protected $guarded = ['id', 'clinic_id', 'patient_id'];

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

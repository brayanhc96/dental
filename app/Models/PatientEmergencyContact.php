<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClinic;
use App\Support\PatientsClinical\ClinicalCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Contacto de emergencia (1:1). Al borrarlo se archiva; guardarlo de nuevo lo reactiva.
 * Réplica de DentalPin `patients_clinical`.
 */
class PatientEmergencyContact extends Model
{
    use BelongsToClinic;

    protected $table = 'patient_emergency_contacts';

    protected $guarded = ['id', 'clinic_id', 'patient_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_legal_guardian' => 'boolean',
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

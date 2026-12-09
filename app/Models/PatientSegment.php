<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Grupo o etiqueta de paciente para campañas (DentalPin `patient_segments`).
 */
class PatientSegment extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id', 'clinic_id'];

    /**
     * @return HasMany<PatientSegmentLink, $this>
     */
    public function links(): HasMany
    {
        return $this->hasMany(PatientSegmentLink::class, 'segment_id');
    }

    /**
     * @return BelongsToMany<Patient, $this>
     */
    public function patients(): BelongsToMany
    {
        return $this->belongsToMany(Patient::class, 'patient_segment_links')
            ->withTimestamps();
    }
}

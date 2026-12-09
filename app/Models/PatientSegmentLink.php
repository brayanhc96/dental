<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatientSegmentLink extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id', 'clinic_id'];

    /**
     * @return BelongsTo<PatientSegment, $this>
     */
    public function segment(): BelongsTo
    {
        return $this->belongsTo(PatientSegment::class, 'segment_id');
    }

    /**
     * @return BelongsTo<Patient, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}

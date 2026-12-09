<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Interacción conocida entre dos medicamentos de referencia (par en orden canónico a < b).
 *
 * @property string $risk_note
 * @property bool $is_active
 */
class ReferenceInteraction extends Model
{
    use BelongsToClinic;

    protected $table = 'medical_reference_interactions';

    protected $guarded = ['id', 'clinic_id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * @return BelongsTo<ReferenceMedication, $this>
     */
    public function medicationA(): BelongsTo
    {
        return $this->belongsTo(ReferenceMedication::class, 'medication_a_id');
    }

    /**
     * @return BelongsTo<ReferenceMedication, $this>
     */
    public function medicationB(): BelongsTo
    {
        return $this->belongsTo(ReferenceMedication::class, 'medication_b_id');
    }
}

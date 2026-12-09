<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Enfermedad de referencia que contraindica un medicamento de referencia.
 *
 * @property string $risk_note
 * @property bool $is_active
 */
class ReferenceContraindication extends Model
{
    use BelongsToClinic;

    protected $table = 'medical_reference_contraindications';

    protected $guarded = ['id', 'clinic_id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * @return BelongsTo<ReferenceDisease, $this>
     */
    public function disease(): BelongsTo
    {
        return $this->belongsTo(ReferenceDisease::class, 'disease_id');
    }

    /**
     * @return BelongsTo<ReferenceMedication, $this>
     */
    public function medication(): BelongsTo
    {
        return $this->belongsTo(ReferenceMedication::class, 'medication_id');
    }
}

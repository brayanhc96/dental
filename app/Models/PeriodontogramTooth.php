<?php

namespace App\Models;

use App\Enums\PerioPrognosis;
use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Datos por pieza dentro de un examen periodontal.
 *
 * @property int $id
 * @property int $snapshot_id
 * @property int $tooth_number
 * @property bool $is_present
 * @property bool $is_implant
 * @property int|null $mobility
 * @property string|null $furcation_buccal
 * @property string|null $furcation_lingual
 * @property PerioPrognosis|null $prognosis
 * @property int|null $keratinized_gingiva_mm
 */
class PeriodontogramTooth extends Model
{
    use BelongsToClinic;

    protected $table = 'periodontogram_teeth';

    protected $guarded = ['id', 'clinic_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tooth_number' => 'integer',
            'is_present' => 'boolean',
            'is_implant' => 'boolean',
            'mobility' => 'integer',
            'prognosis' => PerioPrognosis::class,
            'keratinized_gingiva_mm' => 'integer',
        ];
    }

    /** @return BelongsTo<PeriodontogramSnapshot, $this> */
    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(PeriodontogramSnapshot::class, 'snapshot_id');
    }
}

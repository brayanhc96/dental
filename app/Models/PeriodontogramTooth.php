<?php

namespace App\Models;

use App\Enums\PerioFurcation;
use App\Enums\PerioPrognosis;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pieza permanente dentro de una sesión del periodontograma (métricas por pieza).
 * La clínica se hereda de la sesión: solo se accede a través de PeriodontogramService.
 *
 * @property int $id
 * @property int $snapshot_id
 * @property int $tooth_number
 * @property bool $is_present
 * @property bool $is_implant
 * @property int|null $mobility
 * @property PerioPrognosis|null $prognosis
 * @property PerioFurcation|null $furcation_buccal
 * @property PerioFurcation|null $furcation_lingual
 * @property int|null $keratinized_gingiva_mm
 */
class PeriodontogramTooth extends Model
{
    protected $table = 'periodontogram_teeth';

    protected $guarded = ['id'];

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
            'furcation_buccal' => PerioFurcation::class,
            'furcation_lingual' => PerioFurcation::class,
            'keratinized_gingiva_mm' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<PeriodontogramSnapshot, $this>
     */
    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(PeriodontogramSnapshot::class, 'snapshot_id');
    }

    /**
     * @return HasMany<PeriodontogramSite, $this>
     */
    public function sites(): HasMany
    {
        return $this->hasMany(PeriodontogramSite::class, 'tooth_id');
    }
}

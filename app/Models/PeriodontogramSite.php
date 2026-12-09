<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uno de los seis sitios de sondaje de una pieza (MV V DV ML L DL). Se crea solo cuando se registra algo.
 *
 * @property int $id
 * @property int $tooth_number
 * @property string $site_code
 * @property int|null $probing_depth_mm
 * @property int|null $gingival_margin_mm
 * @property bool $bleeding_on_probing
 * @property bool $plaque
 * @property bool $suppuration
 */
class PeriodontogramSite extends Model
{
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tooth_number' => 'integer',
            'probing_depth_mm' => 'integer',
            'gingival_margin_mm' => 'integer',
            'bleeding_on_probing' => 'boolean',
            'plaque' => 'boolean',
            'suppuration' => 'boolean',
        ];
    }

    /** Nivel de inserción clínica del sitio = sondaje + margen (margen positivo = recesión). */
    public function cal(): ?int
    {
        if ($this->probing_depth_mm === null || $this->gingival_margin_mm === null) {
            return null;
        }

        return $this->probing_depth_mm + $this->gingival_margin_mm;
    }

    /**
     * @return BelongsTo<PeriodontogramTooth, $this>
     */
    public function tooth(): BelongsTo
    {
        return $this->belongsTo(PeriodontogramTooth::class, 'tooth_id');
    }
}

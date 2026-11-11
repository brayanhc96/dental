<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uno de los 6 sitios de sondaje de una pieza (MV, V, DV, ML, L, DL). Se crea al primer dato.
 * CAL = profundidad de sondaje + margen gingival (margen negativo = agrandamiento).
 *
 * @property int $id
 * @property int $snapshot_id
 * @property int $tooth_number
 * @property string $site_code
 * @property int|null $probing_depth_mm
 * @property int|null $gingival_margin_mm
 * @property bool $bleeding
 * @property bool $plaque
 * @property bool $suppuration
 */
class PeriodontogramSite extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id', 'clinic_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tooth_number' => 'integer',
            'probing_depth_mm' => 'integer',
            'gingival_margin_mm' => 'integer',
            'bleeding' => 'boolean',
            'plaque' => 'boolean',
            'suppuration' => 'boolean',
        ];
    }

    public function cal(): ?int
    {
        if ($this->probing_depth_mm === null || $this->gingival_margin_mm === null) {
            return null;
        }

        return $this->probing_depth_mm + $this->gingival_margin_mm;
    }

    /** @return BelongsTo<PeriodontogramSnapshot, $this> */
    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(PeriodontogramSnapshot::class, 'snapshot_id');
    }
}

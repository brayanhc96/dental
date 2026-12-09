<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Línea de medicamento de una receta. El texto libre siempre vale; `catalog_ref` es un enlace blando
 * al catálogo (sin FK), como en DentalPin.
 */
class PrescriptionItem extends Model
{
    use BelongsToClinic;

    /** Campos de una línea, en el orden en que se muestran. */
    public const FIELDS = ['medication_name', 'dosage', 'unit', 'route', 'frequency', 'duration', 'instructions'];

    protected $guarded = ['id', 'clinic_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'catalog_ref' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    /** @return BelongsTo<Prescription, $this> */
    public function prescription(): BelongsTo
    {
        return $this->belongsTo(Prescription::class);
    }

    /** Resumen de una línea: «Amoxicilina 500 mg — 500 mg, cada 8 h × 7 días». */
    public function summary(): string
    {
        $text = $this->medication_name;
        $dose = trim(($this->dosage ?? '').' '.($this->unit ?? ''));

        if ($dose !== '') {
            $text .= ' — '.$dose;
        }

        if (filled($this->frequency)) {
            $text .= ', '.$this->frequency;
        }

        if (filled($this->duration)) {
            $text .= ' × '.$this->duration;
        }

        return $text;
    }
}

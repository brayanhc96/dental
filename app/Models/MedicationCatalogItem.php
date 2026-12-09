<?php

namespace App\Models;

use App\Enums\MedicationForm;
use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Medicamento del vademécum de la clínica (réplica de DentalPin `medication_catalog`).
 * Fuente de autocompletado para las recetas; las recetas guardan su propia copia del texto.
 *
 * @property MedicationForm $form
 * @property bool $requires_prescription
 * @property bool $is_active
 */
class MedicationCatalogItem extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id', 'clinic_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'form' => MedicationForm::class,
            'requires_prescription' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @param  Builder<MedicationCatalogItem>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** Texto «500 mg» para mostrar la dosis con su unidad. */
    public function strength(): string
    {
        return trim(($this->dose ?? '').' '.($this->unit ?? ''));
    }
}

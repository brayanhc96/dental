<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Ítem de la lista de referencia médica (réplica DentalPin `medical_reference`). Desactivar es suave.
 *
 * @property string $name
 * @property bool $is_active
 */
class ReferenceMedication extends Model
{
    use BelongsToClinic;

    protected $table = 'medical_reference_medications';

    protected $guarded = ['id', 'clinic_id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}

<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;

/**
 * Combinación favorita de medicamentos de la clínica para llenar un borrador en un clic
 * (DentalPin `prescription_templates`). No tiene relación con las plantillas de documento PDF.
 *
 * @property list<array<string, mixed>> $items
 */
class PrescriptionTemplate extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id', 'clinic_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'items' => 'array',
        ];
    }
}

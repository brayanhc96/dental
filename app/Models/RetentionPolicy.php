<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Regla de conservación por categoría de datos (réplica DentalPin `retention_policies`). Solo las categorías
 * con campos suprimibles (email, phone, identity) pueden borrarse; las demás (p. ej. «clinical») documentan
 * el plazo y siempre se conservan.
 *
 * @property int $id
 * @property string $data_category
 * @property int $retention_years
 * @property ?Carbon $legal_hold_until
 * @property bool $is_active
 */
class RetentionPolicy extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id', 'clinic_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'retention_years' => 'integer',
            'legal_hold_until' => 'date',
            'is_active' => 'boolean',
        ];
    }
}

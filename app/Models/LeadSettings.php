<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Límite diario y contador de hoy del formulario web (una fila por clínica, creada al primer uso).
 *
 * @property int $clinic_id
 * @property int $daily_cap
 * @property int $day_count
 * @property Carbon|null $day_count_date
 */
class LeadSettings extends Model
{
    protected $table = 'leads_settings';

    protected $primaryKey = 'clinic_id';

    public $incrementing = false;

    public const CREATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'daily_cap' => 'integer',
            'day_count' => 'integer',
            'day_count_date' => 'date',
        ];
    }
}

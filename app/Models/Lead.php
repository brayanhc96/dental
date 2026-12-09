<?php

namespace App\Models;

use App\Enums\LeadStatus;
use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Prospecto del formulario web (réplica DentalPin `leads`).
 * Solo LeadIntakeService::route() crea filas: así una consulta de un paciente existente nunca duplica.
 *
 * @property LeadStatus $status
 * @property list<string>|null $availability_days
 */
class Lead extends Model
{
    use BelongsToClinic;

    public const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    public const DAY_LABELS = ['mon' => 'L', 'tue' => 'M', 'wed' => 'X', 'thu' => 'J', 'fri' => 'V', 'sat' => 'S', 'sun' => 'D'];

    public const SLOTS = ['morning' => 'Mañanas', 'afternoon' => 'Tardes', 'evening' => 'Noches'];

    protected $guarded = ['id', 'clinic_id'];

    protected function casts(): array
    {
        return [
            'status' => LeadStatus::class,
            'availability_days' => 'array',
            'converted_at' => 'datetime',
        ];
    }

    /**
     * Lista canónica lun..dom sin duplicados; null si queda vacía.
     *
     * @param  array<int, mixed>|null  $days
     * @return list<string>|null
     */
    public static function canonicalDays(?array $days): ?array
    {
        if ($days === null) {
            return null;
        }

        $out = array_values(array_filter(self::DAYS, fn (string $d) => in_array($d, $days, true)));

        return $out === [] ? null : $out;
    }

    /**
     * @return BelongsTo<Patient, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}

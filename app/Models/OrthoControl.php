<?php

namespace App\Models;

use App\Enums\OrthoHygiene;
use App\Models\Concerns\BelongsToClinic;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Control (visita) de un caso de ortodoncia. `performed_at` en UTC; el próximo control es la fecha local
 * (Lima) del control + `next_control_weeks` semanas, calculada, nunca guardada.
 *
 * @property int $id
 * @property int $case_id
 * @property Carbon $performed_at
 * @property ?int $performed_by
 * @property ?string $upper_wire
 * @property ?string $lower_wire
 * @property list<string> $procedures
 * @property ?string $procedures_other
 * @property ?int $aligner_number
 * @property ?OrthoHygiene $hygiene
 * @property ?string $notes
 * @property ?int $next_control_weeks
 * @property ?int $appointment_id
 */
class OrthoControl extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id', 'clinic_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'performed_at' => 'datetime',
            'procedures' => 'array',
            'aligner_number' => 'integer',
            'hygiene' => OrthoHygiene::class,
            'next_control_weeks' => 'integer',
            'appointment_id' => 'integer',
            // Texto clínico cifrado (COMPARTIDO §4).
            'notes' => 'encrypted',
            'procedures_other' => 'encrypted',
        ];
    }

    /** @return BelongsTo<OrthoCase, $this> */
    public function orthoCase(): BelongsTo
    {
        return $this->belongsTo(OrthoCase::class, 'case_id');
    }

    /** @return BelongsTo<User, $this> */
    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }

    /** @return BelongsTo<Appointment, $this> */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function nextDue(): ?CarbonImmutable
    {
        if ($this->next_control_weeks === null) {
            return null;
        }

        return ClinicClock::toLocal($this->performed_at)->startOfDay()->addWeeks($this->next_control_weeks);
    }
}

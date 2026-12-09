<?php

namespace App\Models;

use App\Enums\ArcoRequestStatus;
use App\Enums\ArcoRequestType;
use App\Models\Concerns\BelongsToClinic;
use App\Support\ClinicClock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Solicitud ARCO del titular (réplica DentalPin `gdpr_requests`). Registro de rendición de cuentas:
 * no se borra; solo cambia de estado y notas.
 *
 * @property int $id
 * @property ?int $patient_id
 * @property string $requester_name
 * @property string $requester_email
 * @property ArcoRequestType $request_type
 * @property ArcoRequestStatus $status
 * @property Carbon $received_at
 * @property Carbon $deadline_at
 * @property ?Carbon $resolved_at
 * @property ?string $notes
 */
class ArcoRequest extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id', 'clinic_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'request_type' => ArcoRequestType::class,
            'status' => ArcoRequestStatus::class,
            'received_at' => 'datetime',
            'deadline_at' => 'datetime',
            'resolved_at' => 'datetime',
            'patient_id' => 'integer',
            // Las notas pueden citar datos del titular: se guardan cifradas.
            'notes' => 'encrypted',
        ];
    }

    /** Abierta y con el plazo ya vencido. */
    public function isOverdue(): bool
    {
        return ! $this->status->isResolved() && $this->deadline_at->lt(ClinicClock::now());
    }

    /**
     * @return BelongsTo<Patient, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}

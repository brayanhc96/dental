<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\LabImpressionType;
use App\Enums\LabOrderStatus;
use App\Enums\LabWorkType;
use App\Models\Concerns\BelongsToClinic;
use App\Support\ClinicClock;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Trabajo enviado a un laboratorio externo para un paciente. No se borra: se cancela con su estado.
 *
 * @property LabWorkType $work_type
 * @property LabImpressionType|null $impression_type
 * @property LabOrderStatus $status
 * @property Carbon $sent_date
 * @property Carbon|null $expected_date
 * @property Carbon|null $received_date
 * @property Money|null $cost
 */
class LabOrder extends Model
{
    use BelongsToClinic;

    /** Guía de color VITA clásica (la misma lista cerrada que DentalPin). */
    public const SHADES = ['A1', 'A2', 'A3', 'A3.5', 'A4', 'B1', 'B2', 'B3', 'B4', 'C1', 'C2', 'C3', 'C4', 'D2', 'D3', 'D4'];

    protected $guarded = ['id', 'clinic_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'work_type' => LabWorkType::class,
            'impression_type' => LabImpressionType::class,
            'status' => LabOrderStatus::class,
            'sent_date' => 'date',
            'expected_date' => 'date',
            'received_date' => 'date',
            'cost' => MoneyCast::class,
        ];
    }

    /** Pendiente (enviada, en proceso o lista) y con fecha prevista ya pasada. */
    public function isOverdue(): bool
    {
        return $this->status->isOpen()
            && $this->expected_date !== null
            && $this->expected_date->toDateString() < ClinicClock::today()->toDateString();
    }

    /** @param  Builder<LabOrder>  $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', array_map(fn (LabOrderStatus $s) => $s->value, array_filter(LabOrderStatus::cases(), fn (LabOrderStatus $s) => $s->isOpen())));
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return BelongsTo<Contact, $this> */
    public function lab(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'lab_contact_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

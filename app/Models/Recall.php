<?php

namespace App\Models;

use App\Enums\RecallPriority;
use App\Enums\RecallReason;
use App\Enums\RecallStatus;
use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property RecallStatus $status
 * @property RecallReason $reason
 * @property RecallPriority $priority
 * @property Carbon $due_month
 * @property Carbon|null $due_date
 */
class Recall extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id', 'clinic_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'due_month' => 'date',
            'due_date' => 'date',
            'reason' => RecallReason::class,
            'priority' => RecallPriority::class,
            'status' => RecallStatus::class,
            'last_contact_attempt_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return BelongsTo<Appointment, $this> */
    public function linkedAppointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class, 'linked_appointment_id');
    }

    /** @return HasMany<RecallContactAttempt, $this> */
    public function attempts(): HasMany
    {
        return $this->hasMany(RecallContactAttempt::class);
    }
}

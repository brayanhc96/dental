<?php

namespace App\Models;

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Models\Concerns\BelongsToClinic;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property AppointmentStatus $status
 * @property AppointmentSource $source
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 */
class Appointment extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => AppointmentStatus::class,
            'source' => AppointmentSource::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'checked_in_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'reminder_sent_at' => 'datetime',
        ];
    }

    public function isLate(): bool
    {
        if (! in_array($this->status, [AppointmentStatus::Scheduled, AppointmentStatus::Confirmed], true)) {
            return false;
        }

        return ClinicClock::now()->greaterThan(ClinicClock::toLocal($this->starts_at)->addMinutes(10));
    }

    /**
     * @param  Builder<Appointment>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->can('appointments.view_all')) {
            return;
        }

        if ($user->can('appointments.view_own')) {
            $query->where($query->getModel()->getTable().'.dentist_id', $user->id);

            return;
        }

        $query->whereRaw('0 = 1');
    }

    /**
     * @return BelongsTo<Patient, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function dentist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dentist_id');
    }

    /**
     * @return BelongsTo<Room, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /**
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function startsAtUtc(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->starts_at)->utc();
    }

    public function endsAtUtc(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->ends_at)->utc();
    }
}

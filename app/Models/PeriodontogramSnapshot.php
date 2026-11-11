<?php

namespace App\Models;

use App\Enums\PeriodontogramStatus;
use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Examen periodontal (snapshot). Borrador editable; cerrado inmutable con índices congelados.
 *
 * @property int $id
 * @property int $clinic_id
 * @property int $patient_id
 * @property PeriodontogramStatus $status
 * @property int|null $draft_marker
 * @property Carbon $recorded_on
 * @property int|null $recorded_by
 * @property Carbon|null $closed_at
 * @property int|null $closed_by
 * @property string|null $notes
 * @property array<string, int|float>|null $indices
 */
class PeriodontogramSnapshot extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id', 'clinic_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PeriodontogramStatus::class,
            'draft_marker' => 'integer',
            'recorded_on' => 'date',
            'closed_at' => 'datetime',
            'indices' => 'array',
        ];
    }

    public function isDraft(): bool
    {
        return $this->status === PeriodontogramStatus::Draft;
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** @return BelongsTo<User, $this> */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /** @return HasMany<PeriodontogramTooth, $this> */
    public function teeth(): HasMany
    {
        return $this->hasMany(PeriodontogramTooth::class, 'snapshot_id');
    }

    /** @return HasMany<PeriodontogramSite, $this> */
    public function sites(): HasMany
    {
        return $this->hasMany(PeriodontogramSite::class, 'snapshot_id');
    }
}

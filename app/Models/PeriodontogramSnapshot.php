<?php

namespace App\Models;

use App\Enums\PerioSnapshotStatus;
use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Sesión fechada del periodontograma (SEPA). Cerrada = inmutable; los índices quedan congelados en `indices`.
 *
 * @property int $id
 * @property int $patient_id
 * @property PerioSnapshotStatus $status
 * @property Carbon $recorded_at
 * @property Carbon|null $closed_at
 * @property array{bop_pct: float, pi_pct: float, cal_mean_mm: float, deep_pockets_count: int}|null $indices
 * @property string|null $notes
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
            'status' => PerioSnapshotStatus::class,
            'recorded_at' => 'datetime',
            'closed_at' => 'datetime',
            'indices' => 'array',
        ];
    }

    public function isDraft(): bool
    {
        return $this->status === PerioSnapshotStatus::Draft;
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
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /**
     * @return HasMany<PeriodontogramTooth, $this>
     */
    public function teeth(): HasMany
    {
        return $this->hasMany(PeriodontogramTooth::class, 'snapshot_id');
    }

    /**
     * @return HasMany<PeriodontogramSite, $this>
     */
    public function sites(): HasMany
    {
        return $this->hasMany(PeriodontogramSite::class, 'snapshot_id');
    }
}

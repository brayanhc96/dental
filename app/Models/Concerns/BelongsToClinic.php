<?php

namespace App\Models\Concerns;

use App\Models\Clinic;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToClinic
{
    public static function bootBelongsToClinic(): void
    {
        static::addGlobalScope('clinic', function (Builder $builder): void {
            $clinicId = self::authenticatedClinicId();

            if ($clinicId === null) {
                return;
            }

            $builder->where($builder->getModel()->getTable().'.clinic_id', $clinicId);
        });

        static::creating(function (Model $model): void {
            if ($model->getAttribute('clinic_id') !== null) {
                return;
            }

            $clinicId = self::authenticatedClinicId();

            if ($clinicId !== null) {
                $model->setAttribute('clinic_id', $clinicId);
            }
        });
    }

    /**
     * @return BelongsTo<Clinic, $this>
     */
    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class);
    }

    private static function authenticatedClinicId(): ?int
    {
        $guard = auth()->guard('web');

        if (! $guard->hasUser()) {
            return null;
        }

        $user = $guard->user();

        if (! $user instanceof User) {
            return null;
        }

        $clinicId = $user->getAttribute('clinic_id');

        if (! is_numeric($clinicId)) {
            return null;
        }

        return (int) $clinicId;
    }
}

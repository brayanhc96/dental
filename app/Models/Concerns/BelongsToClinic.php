<?php

namespace App\Models\Concerns;

use App\Models\Clinic;
use App\Models\User;
use App\Support\ClinicContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToClinic
{
    public static function bootBelongsToClinic(): void
    {
        static::addGlobalScope('clinic', function (Builder $builder): void {
            $clinicId = self::resolvedClinicId();

            if ($clinicId === null) {
                // Login y sesión resuelven User antes de tener clinic_id en contexto.
                if ($builder->getModel()->getTable() === (new User)->getTable()) {
                    return;
                }

                $builder->whereRaw('1 = 0');

                return;
            }

            $builder->where($builder->getModel()->getTable().'.clinic_id', $clinicId);
        });

        static::creating(function (Model $model): void {
            if ($model->getAttribute('clinic_id') !== null) {
                return;
            }

            $clinicId = self::resolvedClinicId();

            if ($clinicId !== null) {
                $model->setAttribute('clinic_id', $clinicId);
            }
        });
    }

    private static function resolvedClinicId(): ?int
    {
        $authId = self::authenticatedClinicId();

        if ($authId !== null) {
            return $authId;
        }

        return ClinicContext::id();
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

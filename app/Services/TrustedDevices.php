<?php

namespace App\Services;

use App\Models\TrustedDevice;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

class TrustedDevices
{
    public const TRUST_DAYS = 30;

    public function trust(?User $user = null): string
    {
        $user ??= Auth::user();

        if (! $user instanceof User) {
            throw new \InvalidArgumentException('Debes iniciar sesión para habilitar esta PC.');
        }

        $token = Str::random(40);

        TrustedDevice::query()->create([
            'clinic_id' => $user->clinic_id,
            'created_by' => $user->id,
            'token_hash' => hash('sha256', $token),
            'last_used_at' => now(),
            'expires_at' => now()->addDays(self::TRUST_DAYS),
        ]);

        $this->queueDeviceCookie($token);

        return $token;
    }

    public function findCurrent(): ?TrustedDevice
    {
        $token = request()->cookie('trusted_device');

        if (! is_string($token) || $token === '') {
            return null;
        }

        return TrustedDevice::query()
            ->withoutGlobalScope('clinic')
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('revoked_at')
            ->where(function ($query): void {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            })
            ->first();
    }

    public function revokeAllForClinic(int $clinicId): int
    {
        return TrustedDevice::query()
            ->withoutGlobalScope('clinic')
            ->where('clinic_id', $clinicId)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }

    public function revokeForClinicOnPinChange(User $user): void
    {
        TrustedDevice::query()
            ->withoutGlobalScope('clinic')
            ->where('clinic_id', $user->clinic_id)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);

        Cookie::queue(Cookie::forget('trusted_device'));
    }

    private function queueDeviceCookie(string $token): void
    {
        Cookie::queue(cookie(
            'trusted_device',
            $token,
            60 * 24 * self::TRUST_DAYS,
            '/',
            config('session.domain'),
            (bool) config('session.secure'),
            true,
            false,
            config('session.same_site', 'lax') ?? 'lax',
        ));
    }
}

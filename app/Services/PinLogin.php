<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class PinLogin
{
    public function __construct(
        private TrustedDevices $devices,
        private AuditLogger $audit,
    ) {}

    public function attempt(string $email, string $pin): User
    {
        $device = $this->devices->findCurrent();

        if ($device === null) {
            throw ValidationException::withMessages([
                'pin' => 'Esta PC no está habilitada para entrar con PIN.',
            ]);
        }

        $ipKey = 'pin-login|'.request()->ip().'|'.$device->token_hash;
        $accountKey = 'pin-login|'.strtolower($email).'|'.$device->token_hash;

        if (RateLimiter::tooManyAttempts($ipKey, 5) || RateLimiter::tooManyAttempts($accountKey, 5)) {
            throw ValidationException::withMessages([
                'pin' => 'Demasiados intentos de PIN. Vuelve a intentarlo en 5 minutos.',
            ]);
        }

        $user = User::query()
            ->withoutGlobalScope('clinic')
            ->where('email', $email)
            ->where('is_active', true)
            ->first();

        if (! $user instanceof User || ! is_string($user->pin_hash) || ! Hash::check($pin, $user->pin_hash)) {
            RateLimiter::hit($ipKey, 300);
            RateLimiter::hit($accountKey, 300);

            $this->audit->log('auth.pin_failed', $user instanceof User ? $user : null, [], [
                'email' => $email,
            ]);

            throw ValidationException::withMessages([
                'pin' => 'PIN incorrecto.',
            ]);
        }

        if ((int) $device->clinic_id !== (int) $user->clinic_id) {
            RateLimiter::hit($ipKey, 300);
            RateLimiter::hit($accountKey, 300);

            $this->audit->log('auth.pin_failed', $user, [], [
                'email' => $email,
                'reason' => 'clinic_mismatch',
            ]);

            throw ValidationException::withMessages([
                'pin' => 'PIN incorrecto.',
            ]);
        }

        RateLimiter::clear($ipKey);
        RateLimiter::clear($accountKey);
        $device->forceFill(['last_used_at' => now()])->save();
        Auth::login($user);

        return $user;
    }
}

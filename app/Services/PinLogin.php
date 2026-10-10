<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class PinLogin
{
    public function __construct(private TrustedDevices $devices) {}

    public function attempt(string $email, string $pin): User
    {
        $device = $this->devices->findCurrent();

        if ($device === null) {
            throw ValidationException::withMessages([
                'pin' => 'Esta PC no está habilitada para entrar con PIN.',
            ]);
        }

        $key = 'pin-login|'.request()->ip().'|'.$device->token_hash;

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'pin' => 'Demasiados intentos de PIN. Vuelve a intentarlo en 5 minutos.',
            ]);
        }

        $user = User::query()->where('email', $email)->where('is_active', true)->first();

        if (! $user instanceof User || ! is_string($user->pin_hash) || ! Hash::check($pin, $user->pin_hash)) {
            RateLimiter::hit($key, 300);

            throw ValidationException::withMessages([
                'pin' => 'PIN incorrecto.',
            ]);
        }

        RateLimiter::clear($key);
        $device->forceFill(['last_used_at' => now()])->save();
        Auth::login($user);

        return $user;
    }
}

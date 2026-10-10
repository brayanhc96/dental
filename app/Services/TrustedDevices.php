<?php

namespace App\Services;

use App\Models\TrustedDevice;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

class TrustedDevices
{
    public function trust(): string
    {
        $token = Str::random(40);

        TrustedDevice::query()->create([
            'token_hash' => hash('sha256', $token),
            'last_used_at' => now(),
        ]);

        Cookie::queue(cookie('trusted_device', $token, 60 * 24 * 30));

        return $token;
    }

    public function findCurrent(): ?TrustedDevice
    {
        $token = request()->cookie('trusted_device');

        if (! is_string($token) || $token === '') {
            return null;
        }

        return TrustedDevice::query()
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('revoked_at')
            ->first();
    }
}

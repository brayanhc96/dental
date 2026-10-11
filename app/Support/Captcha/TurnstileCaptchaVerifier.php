<?php

namespace App\Support\Captcha;

use Illuminate\Support\Facades\Http;

/** Cloudflare Turnstile (siteverify). Sin secreto configurado rechaza siempre (fail closed). */
final class TurnstileCaptchaVerifier implements CaptchaVerifier
{
    public function verify(?string $token, ?string $remoteIp): bool
    {
        $secret = (string) config('public_api.turnstile.secret', '');

        if ($secret === '' || $token === null || $token === '') {
            return false;
        }

        try {
            $response = Http::asForm()->timeout(5)->post((string) config('public_api.turnstile.verify_url'), [
                'secret' => $secret,
                'response' => $token,
                'remoteip' => $remoteIp,
            ]);
        } catch (\Throwable) {
            return false;
        }

        return $response->successful() && $response->json('success') === true;
    }
}

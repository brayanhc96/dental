<?php

namespace App\Support\Captcha;

/** Solo pruebas: acepta el token «test-ok». Se enlaza únicamente en el entorno testing. */
final class FakeCaptchaVerifier implements CaptchaVerifier
{
    public function verify(?string $token, ?string $remoteIp): bool
    {
        return $token === 'test-ok';
    }
}

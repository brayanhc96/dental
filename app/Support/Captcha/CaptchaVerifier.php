<?php

namespace App\Support\Captcha;

interface CaptchaVerifier
{
    public function verify(?string $token, ?string $remoteIp): bool;
}

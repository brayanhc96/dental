<?php

namespace App\Support;

/** Enlaces wa.me sin API: el usuario abre el enlace por clic (Perú, prefijo 51). */
final class WhatsAppLink
{
    public static function url(?string $phone, string $text): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone) ?? '';

        if (strlen($digits) === 9) {
            $digits = '51'.$digits;
        }

        if (strlen($digits) < 11 || strlen($digits) > 15) {
            return null;
        }

        return 'https://wa.me/'.$digits.'?text='.rawurlencode($text);
    }
}

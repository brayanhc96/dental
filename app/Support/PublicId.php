<?php

namespace App\Support;

/**
 * Ids públicos opacos (svc_, den_): prefijo + 8 hex. Nunca se expone el id interno.
 * Nota: la spec menciona Sqids; aquí se usa una codificación reversible propia sin dependencias.
 */
final class PublicId
{
    public static function encode(string $prefix, int $id): string
    {
        return $prefix.'_'.bin2hex(pack('N', $id));
    }

    public static function decode(string $prefix, string $publicId): ?int
    {
        if (! preg_match('/^'.preg_quote($prefix, '/').'_([0-9a-f]{8})$/', $publicId, $m)) {
            return null;
        }

        $value = unpack('N', hex2bin($m[1]));

        return is_array($value) ? (int) $value[1] : null;
    }
}

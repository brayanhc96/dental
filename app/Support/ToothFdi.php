<?php

namespace App\Support;

final class ToothFdi
{
    /**
     * @return array{tooth: ?int, surfaces: list<string>}
     */
    public static function parse(?string $raw): array
    {
        $value = trim((string) $raw);

        if ($value === '') {
            return ['tooth' => null, 'surfaces' => []];
        }

        $tooth = null;
        if (preg_match('/\b([1-8][1-8])\b/', $value, $match) === 1) {
            $tooth = (int) $match[1];
        }

        $surfaces = [];
        if (preg_match('/[-\s(]+([MDVLO]+)\)?$/i', $value, $faces) === 1) {
            $surfaces = array_values(array_unique(str_split(strtoupper($faces[1]))));
        }

        return ['tooth' => $tooth, 'surfaces' => $surfaces];
    }
}

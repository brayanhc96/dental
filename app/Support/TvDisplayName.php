<?php

namespace App\Support;

use App\Models\Patient;
use App\Models\User;

final class TvDisplayName
{
    public static function patient(Patient $patient): string
    {
        $initial = mb_strtoupper(mb_substr(trim($patient->first_names), 0, 1));
        $paternal = mb_strtoupper(trim($patient->paternal_surname));
        $maternal = filled($patient->maternal_surname)
            ? ' '.mb_strtoupper(trim($patient->maternal_surname))
            : '';

        return trim($initial.'. '.$paternal.$maternal);
    }

    public static function professional(User $user): string
    {
        $prefix = filled($user->title_prefix) ? trim($user->title_prefix).' ' : 'Dr(a). ';
        $parts = preg_split('/\s+/u', trim($user->name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($parts === []) {
            return trim($prefix);
        }

        $initial = mb_strtoupper(mb_substr($parts[0], 0, 1));
        $rest = count($parts) > 1
            ? ' '.mb_strtoupper(implode(' ', array_slice($parts, 1)))
            : '';

        return trim($prefix.$initial.$rest);
    }

    public static function callAnnouncement(Patient $patient, string $roomShortCode): string
    {
        $name = self::patient($patient);
        $room = str_replace('-', ' ', $roomShortCode);

        return "Paciente {$name}, pasar al consultorio {$room}";
    }
}

<?php

namespace App\Support;

use App\Enums\Dentition;

/** Orden FDI según NTS 188 (Anexo) para el lienzo simplificado. */
final class Fdi
{
    /**
     * @return list<array{label: string, teeth: list<int>}>
     */
    public static function sections(Dentition $dentition): array
    {
        $permanentUpper = [18, 17, 16, 15, 14, 13, 12, 11, 21, 22, 23, 24, 25, 26, 27, 28];
        $permanentLower = [48, 47, 46, 45, 44, 43, 42, 41, 31, 32, 33, 34, 35, 36, 37, 38];
        $deciduousUpper = [55, 54, 53, 52, 51, 61, 62, 63, 64, 65];
        $deciduousLower = [85, 84, 83, 82, 81, 71, 72, 73, 74, 75];

        return match ($dentition) {
            Dentition::Adult => [
                ['label' => 'Arcada superior', 'teeth' => $permanentUpper],
                ['label' => 'Arcada inferior', 'teeth' => $permanentLower],
            ],
            Dentition::Child => [
                ['label' => 'Arcada superior', 'teeth' => $deciduousUpper],
                ['label' => 'Arcada inferior', 'teeth' => $deciduousLower],
            ],
            Dentition::Mixed => [
                ['label' => 'Superior — permanente', 'teeth' => $permanentUpper],
                ['label' => 'Superior — decidua', 'teeth' => $deciduousUpper],
                ['label' => 'Inferior — decidua', 'teeth' => $deciduousLower],
                ['label' => 'Inferior — permanente', 'teeth' => $permanentLower],
            ],
        };
    }

    public static function defaultForAge(?int $age): Dentition
    {
        if ($age === null) {
            return Dentition::Adult;
        }

        if ($age < 6) {
            return Dentition::Child;
        }

        if ($age < 13) {
            return Dentition::Mixed;
        }

        return Dentition::Adult;
    }
}

<?php

namespace App\Support;

/**
 * Índices periodontales (cálculo puro, sin BD).
 *
 * Denominador de BoP% e IP% = 6 × piezas presentes (criterio SEPA que usa DentalPin): un examen a medias
 * no infla los porcentajes; los sitios sin dato cuentan como "sin hallazgo". Las piezas ausentes no
 * cuentan ni en numerador ni en denominador. Los implantes cuentan como presentes (se sondan).
 *
 * CAL medio = promedio de (PS + MG) solo en sitios con ambos valores (decisión propia: DentalPin divide
 * entre todos los sitios teóricos y subestima el CAL en exámenes parciales).
 */
final class PeriodontalIndices
{
    public const SITES_PER_TOOTH = 6;

    /** Umbral de "sitios ≥ 4 mm" pedido en el brief. */
    public const SITE_THRESHOLD_MM = 4;

    /** Umbral de "piezas con bolsa ≥ 5 mm" (DentalPin). */
    public const DEEP_POCKET_THRESHOLD_MM = 5;

    /**
     * @param  array<int, bool>  $present  número FDI => ¿presente?
     * @param  iterable<array{tooth_number: int, probing_depth_mm: int|null, gingival_margin_mm: int|null, bleeding: bool, plaque: bool, suppuration?: bool}>  $sites
     * @return array{present_teeth: int, total_sites: int, measured_sites: int, bop_pct: float, pi_pct: float, suppuration_sites: int, cal_mean_mm: float|null, sites_4mm: int, deep_teeth_5mm: int}
     */
    public static function compute(array $present, iterable $sites): array
    {
        $presentTeeth = array_keys(array_filter($present));
        $presentSet = array_fill_keys($presentTeeth, true);
        $totalSites = self::SITES_PER_TOOTH * count($presentTeeth);

        $bleeding = 0;
        $plaque = 0;
        $suppuration = 0;
        $measured = 0;
        $calSum = 0;
        $calCount = 0;
        $sites4 = 0;
        $deepTeeth = [];

        foreach ($sites as $site) {
            $tooth = (int) $site['tooth_number'];

            if (! isset($presentSet[$tooth])) {
                continue;
            }

            $pd = $site['probing_depth_mm'];
            $gm = $site['gingival_margin_mm'];

            if ($site['bleeding']) {
                $bleeding++;
            }

            if ($site['plaque']) {
                $plaque++;
            }

            if ($site['suppuration'] ?? false) {
                $suppuration++;
            }

            if ($pd !== null) {
                $measured++;

                if ($pd >= self::SITE_THRESHOLD_MM) {
                    $sites4++;
                }

                if ($pd >= self::DEEP_POCKET_THRESHOLD_MM) {
                    $deepTeeth[$tooth] = true;
                }

                if ($gm !== null) {
                    $calSum += $pd + $gm;
                    $calCount++;
                }
            }
        }

        return [
            'present_teeth' => count($presentTeeth),
            'total_sites' => $totalSites,
            'measured_sites' => $measured,
            'bop_pct' => $totalSites === 0 ? 0.0 : round(100 * $bleeding / $totalSites, 1),
            'pi_pct' => $totalSites === 0 ? 0.0 : round(100 * $plaque / $totalSites, 1),
            'suppuration_sites' => $suppuration,
            'cal_mean_mm' => $calCount === 0 ? null : round($calSum / $calCount, 2),
            'sites_4mm' => $sites4,
            'deep_teeth_5mm' => count($deepTeeth),
        ];
    }
}

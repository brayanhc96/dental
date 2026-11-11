<?php

namespace App\Support;

use App\Services\PeriodontogramService;

/**
 * Geometría del gráfico de líneas del periodontograma (una cara de una arcada).
 *
 * Eje vertical en mm desde el límite amelocementario (LAC = 0); positivo = hacia apical.
 * - Línea de margen gingival: MG.
 * - Línea de fondo de bolsa: MG + PS (= CAL). Si falta MG se asume 0.
 * - Línea de comparación (opcional): fondo de bolsa de otro examen, punteada.
 * En la arcada superior lo apical va hacia arriba; en la inferior, hacia abajo.
 * Cada sitio ocupa COL unidades; el SVG usa preserveAspectRatio="none" para alinearse con la grilla.
 */
final class PeriodontalChart
{
    public const COL = 10;

    public const MM = 4;

    public const CORONAL_MM = 5;

    public const APICAL_MM = 15;

    /**
     * @param  list<int>  $teeth  orden de pantalla
     * @param  array<int, array{tooth: array<string, mixed>, sites: array<string, array<string, mixed>>}>  $grid
     * @param  'buccal'|'lingual'  $face
     * @param  array<int, array{tooth: array<string, mixed>, sites: array<string, array<string, mixed>>}>|null  $compareGrid
     * @return array{width: int, height: int, baseline: float, gridlines: list<float>, absent: list<int>, margin: list<string>, pocket: list<string>, compare: list<string>}
     */
    public static function build(array $teeth, array $grid, string $face, bool $apicalUp, ?array $compareGrid = null): array
    {
        $height = (self::CORONAL_MM + self::APICAL_MM) * self::MM;
        $baseline = $apicalUp ? $height - self::CORONAL_MM * self::MM : self::CORONAL_MM * self::MM;
        $y = fn (int $mm): float => $apicalUp
            ? $baseline - self::clamp($mm) * self::MM
            : $baseline + self::clamp($mm) * self::MM;

        $absent = [];
        $margin = [[]];
        $pocket = [[]];
        $compare = [[]];

        foreach ($teeth as $index => $tooth) {
            $row = $grid[$tooth] ?? null;

            if ($row === null || ! ($row['tooth']['is_present'] ?? true)) {
                $absent[] = $index * 3 * self::COL;
                $margin[] = [];
                $pocket[] = [];
                $compare[] = [];

                continue;
            }

            foreach (PeriodontogramService::displaySites($tooth, $face) as $k => $code) {
                $x = ($index * 3 + $k + 0.5) * self::COL;
                $site = $row['sites'][$code] ?? [];
                $pd = $site['probing_depth_mm'] ?? null;
                $gm = $site['gingival_margin_mm'] ?? null;

                self::push($margin, $gm === null && $pd === null ? null : $x.','.$y((int) ($gm ?? 0)));
                self::push($pocket, $pd === null ? null : $x.','.$y((int) ($gm ?? 0) + (int) $pd));

                if ($compareGrid !== null) {
                    $other = $compareGrid[$tooth]['sites'][$code] ?? [];
                    $opd = $other['probing_depth_mm'] ?? null;
                    $ogm = $other['gingival_margin_mm'] ?? null;
                    $present = $compareGrid[$tooth]['tooth']['is_present'] ?? true;
                    self::push($compare, $opd === null || ! $present ? null : $x.','.$y((int) ($ogm ?? 0) + (int) $opd));
                }
            }
        }

        return [
            'width' => count($teeth) * 3 * self::COL,
            'height' => $height,
            'baseline' => $baseline,
            'gridlines' => [$y(5), $y(10)],
            'absent' => $absent,
            'margin' => self::flatten($margin),
            'pocket' => self::flatten($pocket),
            'compare' => self::flatten($compare),
        ];
    }

    private static function clamp(int $mm): int
    {
        return max(-self::CORONAL_MM, min(self::APICAL_MM, $mm));
    }

    /**
     * Agrega un punto al tramo abierto o corta la línea si no hay dato.
     *
     * @param  list<list<string>>  $segments
     */
    private static function push(array &$segments, ?string $point): void
    {
        if ($point === null) {
            $segments[] = [];

            return;
        }

        $segments[array_key_last($segments)][] = $point;
    }

    /**
     * @param  list<list<string>>  $segments
     * @return list<string>
     */
    private static function flatten(array $segments): array
    {
        $lines = [];

        foreach ($segments as $points) {
            if ($points === []) {
                continue;
            }

            if (count($points) === 1) {
                // Un punto aislado no dibuja nada en una polilínea: se convierte en un trazo corto.
                [$x, $y] = explode(',', $points[0]);
                $points = [((float) $x - 3).','.$y, ((float) $x + 3).','.$y];
            }

            $lines[] = implode(' ', $points);
        }

        return $lines;
    }
}

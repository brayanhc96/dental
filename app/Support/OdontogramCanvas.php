<?php

namespace App\Support;

use App\Enums\Dentition;
use App\Models\OdontogramFinding;

/**
 * Geometría, pintura y disposición del odontograma NTS 188 (F1-11).
 *
 * Solo presentación: no escribe hallazgos ni aplica reglas de negocio (eso vive en OdontogramService).
 * Cada pieza se dibuja en un marco de 40×72 de arcada superior: raíz arriba, corona abajo y cara
 * vestibular (V) hacia afuera. La arcada inferior se voltea en la vista.
 */
final class OdontogramCanvas
{
    /** Ancho de celda en px: pieza más margen. */
    public const CELL = 48;

    /** Separación entre cuadrantes en px (línea media). */
    public const MIDLINE = 12;

    /** Alto de una fila en px: recuadro 18 + 3 + número 16 + 3 + pieza 80. */
    public const ROW = 120;

    /** Tamaño de la pieza en px a escala 1:1 (viewBox 40×72). */
    public const TOOTH_WIDTH = 44;

    public const TOOTH_HEIGHT = 80;

    /** Alturas en px dentro de la fila por arcada: ápice, corona y número. */
    private const LEVEL_Y = [
        'upper' => ['apex' => 44, 'crown' => 90, 'number' => 29],
        'lower' => ['apex' => 75, 'crown' => 30, 'number' => 91],
    ];

    /** Nivel vertical de cada figura que cruza piezas, según la ubicación indicada en el NTS 188. */
    private const SPAN_LEVEL = [
        'diastema' => 'crown',
        'supernumerary' => 'apex',
        'transposition' => 'number',
        'fusion' => 'number',
        'ortho' => 'apex',
        'bridge' => 'apex',
        'removable' => 'apex',
        'zigzag' => 'apex',
        'denture' => 'apex',
        'edentulous' => 'crown',
    ];

    /**
     * Hallazgos de pieza completa (id del catálogo → figura). El resto solo muestra su sigla en el recuadro.
     * Los dos tipos de número_pieza (fusión, geminación) se dibujan como anillo sobre el número.
     */
    public const TOOTH_SYMBOLS = [
        'pieza_ausente' => 'cross',
        'corona' => 'frame',
        'corona_temporal' => 'frame',
        'espigo_munon' => 'post',
        'tratamiento_conductos' => 'root',
        'pulpotomia' => 'pulp',
        'superficie_desgastada' => 'zone',
        'fractura' => 'fracture',
        'giroversion' => 'curve',
        'pieza_en_clavija' => 'triangle',
        'pieza_en_erupcion' => 'wave',
        'pieza_extruida' => 'extrude',
        'pieza_intruida' => 'intrude',
        'geminacion' => 'ring',
    ];

    /** Hallazgos entre piezas, en rango o de arcada → figura que cruza piezas. */
    public const SPAN_SYMBOLS = [
        'diastema' => 'diastema',
        'pieza_supernumeraria' => 'supernumerary',
        'transposicion' => 'transposition',
        'aparato_ortodontico_fijo' => 'ortho',
        'protesis_parcial_fija' => 'bridge',
        'protesis_parcial_removible' => 'removable',
        'aparato_ortodontico_removible' => 'zigzag',
        'protesis_completa' => 'denture',
        'edentulo_total' => 'edentulous',
        'fusion' => 'fusion',
    ];

    /**
     * Estilo de dibujo de una cara según NTS 188: contorno (6.1.34) o recorrido de fisuras (6.1.35).
     * El resto se pinta con relleno.
     *
     * @var array<string, string>
     */
    private const FACE_STYLES = ['restauracion_temporal' => 'outline', 'sellantes' => 'fissure'];

    /** Nombres de las caras para etiquetas y lectores de pantalla. */
    public const FACE_NAMES = [
        'V' => 'Vestibular',
        'L' => 'Lingual o palatino',
        'M' => 'Mesial',
        'D' => 'Distal',
        'O' => 'Oclusal',
    ];

    /** Vistas del selector de dentición: etiqueta y rango FDI que muestra cada una. */
    public const VIEWS = [
        'adult' => ['label' => 'Permanente', 'range' => '11–48'],
        'child' => ['label' => 'Temporal', 'range' => '51–85'],
        'mixed' => ['label' => 'Mixta', 'range' => 'Permanente y temporal'],
    ];

    public static function isUpper(int $tooth): bool
    {
        return in_array(intdiv($tooth, 10), [1, 2, 5, 6], true);
    }

    public static function isDeciduous(int $tooth): bool
    {
        return in_array(intdiv($tooth, 10), [5, 6, 7, 8], true);
    }

    /** En los cuadrantes 1, 4, 5 y 8 la mesial queda hacia la línea media, a la derecha del dibujo. */
    public static function mesialOnRight(int $tooth): bool
    {
        return in_array(intdiv($tooth, 10), [1, 4, 5, 8], true);
    }

    public static function archOf(int $tooth): string
    {
        return self::isUpper($tooth) ? 'upper' : 'lower';
    }

    /** Forma de la pieza según su posición FDI: incisivo, canino, premolar o molar. */
    public static function type(int $tooth): string
    {
        $position = $tooth % 10;

        return match (true) {
            $position <= 2 => 'incisor',
            $position === 3 => 'canine',
            self::isDeciduous($tooth) || $position >= 6 => 'molar',
            default => 'premolar',
        };
    }

    public static function faceName(string $face, int $tooth): string
    {
        if ($face === 'O' && self::type($tooth) === 'incisor') {
            return 'Incisal';
        }

        return self::FACE_NAMES[$face] ?? $face;
    }

    public static function describe(int $tooth): string
    {
        $type = match (self::type($tooth)) {
            'incisor' => 'Incisivo',
            'canine' => 'Canino',
            'premolar' => 'Premolar',
            default => 'Molar',
        };

        return $type.' '.(self::isUpper($tooth) ? 'superior' : 'inferior')
            .' · '.(self::isDeciduous($tooth) ? 'temporal' : 'permanente');
    }

    /** Dónde está un hallazgo: arcada, rango, pieza y caras. */
    public static function describeFinding(OdontogramFinding $finding): string
    {
        if ($finding->arch !== null) {
            return 'Arcada '.($finding->arch === 'upper' ? 'superior' : 'inferior');
        }

        if ($finding->tooth_to !== null) {
            return 'Piezas '.$finding->tooth.' y '.$finding->tooth_to;
        }

        $place = 'Pieza '.$finding->tooth;
        $surfaces = (array) $finding->surfaces;

        return $surfaces !== [] ? $place.' · caras '.implode(', ', $surfaces) : $place;
    }

    /**
     * Dibujo de una pieza en el marco 40×72. Coordenadas ya redondeadas para el SVG.
     *
     * @return array{type: string, deciduous: bool, box: array{x: float, y: float, w: float, h: float}, inner: array{x: float, y: float, w: float, h: float}, outline: string, faces: array<string, string>, roots: list<string>, rootColumns: list<array{0: float, 1: float}>, fissure: string}
     */
    public static function geometry(int $tooth): array
    {
        $type = self::type($tooth);
        $deciduous = self::isDeciduous($tooth);
        $scale = $deciduous ? 0.88 : 1.0;

        [$width, $radius] = match ($type) {
            'incisor' => [20.0, 5.0],
            'canine' => [22.0, 0.0],
            'premolar' => [26.0, 8.0],
            default => [30.0, 9.0],
        };
        $width *= $scale;
        $radius *= $scale;
        $height = 34.0 * $scale;

        $x0 = 20.0 - $width / 2;
        $x1 = 20.0 + $width / 2;
        $y1 = 62.0;
        $y0 = $y1 - $height;
        $ix0 = $x0 + $width * 0.27;
        $ix1 = $x1 - $width * 0.27;
        $iy0 = $y0 + $height * 0.25;
        $iy1 = $y1 - $height * 0.25;
        $shoulder = $y0 + $height * 0.42;

        $outline = $type === 'canine'
            ? self::polygon([[$x0, $y0], [$x1, $y0], [$x1 - 1.2, $shoulder], [20.0, $y1], [$x0 + 1.2, $shoulder]])
            : self::roundedRect($x0, $y0, $x1, $y1, $radius);

        $left = self::polygon([[$x0, $y0], [$ix0, $iy0], [$ix0, $iy1], [$x0, $y1]]);
        $right = self::polygon([[$x1, $y0], [$ix1, $iy0], [$ix1, $iy1], [$x1, $y1]]);
        $mesial = self::mesialOnRight($tooth);

        $base = $y0 + 1;
        $rootColumns = match (true) {
            $type === 'molar' => $deciduous ? [[13.5, 12.0], [26.5, 12.0]] : [[13.5, 5.0], [26.5, 5.0]],
            $type === 'incisor' => [[20.0, $deciduous ? 10.0 : 4.0]],
            $type === 'canine' => [[20.0, $deciduous ? 8.0 : 2.0]],
            default => [[20.0, 4.0]],
        };
        $halfRoot = match (true) {
            $type === 'molar' => $deciduous ? 4.2 : 4.6,
            $type === 'premolar' => 5.4,
            $type === 'canine' => 4.8,
            default => 4.2,
        };
        $roots = array_map(
            fn (array $column): string => self::root($column[0], $halfRoot, $column[1], $base),
            $rootColumns,
        );

        return [
            'type' => $type,
            'deciduous' => $deciduous,
            'box' => self::rect($x0, $y0, $width, $height),
            'inner' => self::rect($ix0, $iy0, $ix1 - $ix0, $iy1 - $iy0),
            'outline' => $outline,
            'faces' => [
                'V' => self::polygon([[$x0, $y0], [$x1, $y0], [$ix1, $iy0], [$ix0, $iy0]]),
                'L' => self::polygon([[$x0, $y1], [$x1, $y1], [$ix1, $iy1], [$ix0, $iy1]]),
                'O' => self::polygon([[$ix0, $iy0], [$ix1, $iy0], [$ix1, $iy1], [$ix0, $iy1]]),
                'M' => $mesial ? $right : $left,
                'D' => $mesial ? $left : $right,
            ],
            'roots' => $roots,
            'rootColumns' => $rootColumns,
            'fissure' => self::fissure($ix0, $ix1, $iy0, $iy1),
        ];
    }

    /**
     * Pinta cada pieza (caras, figuras, siglas, anillo) y lista las figuras que cruzan piezas.
     *
     * @param  iterable<OdontogramFinding>  $findings
     * @return array{teeth: array<int, array{count: int, faces: array<string, array{condition: string, style: string}>, symbols: list<array{kind: string, condition: string}>, siglas: list<array{text: string, condition: string}>, ring: ?string}>, spans: list<array{kind: string, group: string, condition: string, from: ?int, to: ?int, arch: ?string}>}
     */
    public static function paint(iterable $findings): array
    {
        $teeth = [];
        $spans = [];

        foreach ($findings as $finding) {
            $code = (string) $finding->finding_code;
            $condition = self::value($finding->condition);
            $origin = self::value($finding->origin);
            $tooth = $finding->tooth;

            if (in_array($origin, ['between', 'range', 'arch'], true)) {
                if (isset(self::SPAN_SYMBOLS[$code])) {
                    $spans[] = [
                        'kind' => self::SPAN_SYMBOLS[$code],
                        'group' => $origin,
                        'condition' => $condition,
                        'from' => $tooth,
                        'to' => $finding->tooth_to,
                        'arch' => $finding->arch,
                    ];
                }

                foreach (array_filter([$tooth, $finding->tooth_to]) as $number) {
                    $teeth[$number] ??= self::blank();
                    $teeth[$number]['count']++;
                }

                continue;
            }

            if ($tooth === null) {
                continue;
            }

            $teeth[$tooth] ??= self::blank();
            $teeth[$tooth]['count']++;

            if ($origin === 'surface') {
                foreach ((array) $finding->surfaces as $face) {
                    $teeth[$tooth]['faces'][$face] = [
                        'condition' => $condition,
                        'style' => self::FACE_STYLES[$code] ?? 'fill',
                    ];
                }
            } elseif (isset(self::TOOTH_SYMBOLS[$code])) {
                $kind = self::TOOTH_SYMBOLS[$code];

                if ($kind === 'ring') {
                    $teeth[$tooth]['ring'] = $condition;
                } else {
                    $symbol = ['kind' => $kind, 'condition' => $condition];
                    if ($code === 'giroversion' && in_array($finding->abbreviation, ['H', 'A'], true)) {
                        $symbol['direction'] = (string) $finding->abbreviation;
                    }
                    $teeth[$tooth]['symbols'][] = $symbol;
                }
            }

            if ($finding->abbreviation) {
                $teeth[$tooth]['siglas'][] = ['text' => (string) $finding->abbreviation, 'condition' => $condition];
            }
        }

        ksort($teeth);

        return ['teeth' => $teeth, 'spans' => $spans];
    }

    /**
     * Filas del gráfico según la dentición, con las figuras que cruzan piezas ya ubicadas en px.
     *
     * @param  list<array{kind: string, group: string, condition: string, from: ?int, to: ?int, arch: ?string}>  $spans
     * @return list<array{arch: string, label: string, deciduous: bool, half: int, width: int, cells: list<array{number: int, index: int, x: int}>, overlays: list<array{kind: string, condition: string, x: float, x1: float, x2: float, y: int}>}>
     */
    public static function rows(Dentition $dentition, array $spans): array
    {
        $rows = [];

        foreach (Fdi::sections($dentition) as $section) {
            $teeth = $section['teeth'];
            $half = intdiv(count($teeth), 2);
            $cells = [];

            foreach ($teeth as $index => $tooth) {
                $cells[] = [
                    'number' => $tooth,
                    'index' => $index,
                    'x' => $index * self::CELL + ($index >= $half ? self::MIDLINE : 0),
                ];
            }

            $rows[] = [
                'arch' => self::archOf($teeth[0]),
                'label' => $section['label'],
                'deciduous' => self::isDeciduous($teeth[0]),
                'half' => $half,
                'width' => count($teeth) * self::CELL + self::MIDLINE,
                'cells' => $cells,
                'overlays' => [],
            ];
        }

        foreach ($spans as $span) {
            self::placeSpan($rows, $span);
        }

        return $rows;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array{kind: string, group: string, condition: string, from: ?int, to: ?int, arch: ?string}  $span
     */
    private static function placeSpan(array &$rows, array $span): void
    {
        $level = self::SPAN_LEVEL[$span['kind']] ?? 'apex';

        foreach ($rows as $index => $row) {
            $y = self::LEVEL_Y[$row['arch']][$level];

            if ($span['group'] === 'arch') {
                if ($row['arch'] !== $span['arch'] || $row['cells'] === []) {
                    continue;
                }

                $cells = $row['cells'];
                $rows[$index]['overlays'][] = self::overlay(
                    $span,
                    $cells[0]['x'] + 6.0,
                    $cells[count($cells) - 1]['x'] + self::CELL - 6.0,
                    $y,
                );

                continue;
            }

            $byNumber = [];

            foreach ($row['cells'] as $cell) {
                $byNumber[$cell['number']] = $cell;
            }

            if ($span['from'] === null || $span['to'] === null || ! isset($byNumber[$span['from']], $byNumber[$span['to']])) {
                continue;
            }

            $a = $byNumber[$span['from']]['x'] + self::CELL / 2;
            $b = $byNumber[$span['to']]['x'] + self::CELL / 2;

            $rows[$index]['overlays'][] = self::overlay($span, min($a, $b), max($a, $b), $y);

            return;
        }
    }

    /**
     * @param  array{kind: string, group: string, condition: string, from: ?int, to: ?int, arch: ?string}  $span
     * @return array{kind: string, condition: string, x: float, x1: float, x2: float, y: int}
     */
    private static function overlay(array $span, float $x1, float $x2, int $y): array
    {
        return [
            'kind' => $span['kind'],
            'condition' => $span['condition'],
            'x' => ($x1 + $x2) / 2,
            'x1' => $x1,
            'x2' => $x2,
            'y' => $y,
        ];
    }

    /** Enum de un cast (condition, origin) o texto plano; PHPStan ve los casts como string. */
    private static function value(mixed $attribute): string
    {
        return $attribute instanceof \BackedEnum ? (string) $attribute->value : (string) $attribute;
    }

    /** @return array{count: int, faces: array<string, array{condition: string, style: string}>, symbols: list<array{kind: string, condition: string}>, siglas: list<array{text: string, condition: string}>, ring: ?string} */
    private static function blank(): array
    {
        return ['count' => 0, 'faces' => [], 'symbols' => [], 'siglas' => [], 'ring' => null];
    }

    /** @return array{x: float, y: float, w: float, h: float} */
    private static function rect(float $x, float $y, float $w, float $h): array
    {
        return ['x' => round($x, 2), 'y' => round($y, 2), 'w' => round($w, 2), 'h' => round($h, 2)];
    }

    /** @param list<array{0: float, 1: float}> $points */
    private static function polygon(array $points): string
    {
        $pairs = array_map(fn (array $p): string => self::num($p[0]).' '.self::num($p[1]), $points);

        return 'M'.implode(' L', $pairs).' Z';
    }

    private static function roundedRect(float $x0, float $y0, float $x1, float $y1, float $r): string
    {
        $r = max(0.0, min($r, ($x1 - $x0) / 2, ($y1 - $y0) / 2));
        $n = fn (float $v): string => self::num($v);

        return 'M'.$n($x0 + $r).' '.$n($y0)
            .' H'.$n($x1 - $r)
            .' A'.$n($r).' '.$n($r).' 0 0 1 '.$n($x1).' '.$n($y0 + $r)
            .' V'.$n($y1 - $r)
            .' A'.$n($r).' '.$n($r).' 0 0 1 '.$n($x1 - $r).' '.$n($y1)
            .' H'.$n($x0 + $r)
            .' A'.$n($r).' '.$n($r).' 0 0 1 '.$n($x0).' '.$n($y1 - $r)
            .' V'.$n($y0 + $r)
            .' A'.$n($r).' '.$n($r).' 0 0 1 '.$n($x0 + $r).' '.$n($y0)
            .' Z';
    }

    /** Recorrido de fosas y fisuras en la cara oclusal (sellante, NTS 6.1.35): una cruz suave dentro de la oclusal. */
    private static function fissure(float $x0, float $x1, float $y0, float $y1): string
    {
        $cx = ($x0 + $x1) / 2;
        $cy = ($y0 + $y1) / 2;
        $n = fn (float $v): string => self::num($v);

        return 'M'.$n($x0 + 1).' '.$n($cy)
            .' Q'.$n($cx).' '.$n($cy - 4).' '.$n($x1 - 1).' '.$n($cy)
            .' M'.$n($cx).' '.$n($y0 + 1).' V'.$n($y1 - 1);
    }

    /** Raíz: arranca en la base de la corona, sube hasta el ápice y baja de vuelta. */
    private static function root(float $cx, float $half, float $apex, float $base): string
    {
        $mid = ($base + $apex) / 2 + 1;
        $n = fn (float $v): string => self::num($v);

        return 'M'.$n($cx - $half).' '.$n($base)
            .' C'.$n($cx - $half).' '.$n($mid).' '.$n($cx - 0.6).' '.$n($apex).' '.$n($cx).' '.$n($apex)
            .' C'.$n($cx + 0.6).' '.$n($apex).' '.$n($cx + $half).' '.$n($mid).' '.$n($cx + $half).' '.$n($base)
            .' Z';
    }

    private static function num(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}

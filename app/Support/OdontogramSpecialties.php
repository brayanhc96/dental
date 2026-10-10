<?php

namespace App\Support;

/**
 * Agrupa los hallazgos del catálogo MINSA por área clínica para las pestañas del selector.
 * Es una clasificación de la clínica para navegar, no parte de la norma NTS 188.
 */
final class OdontogramSpecialties
{
    /** @var array<string, array{label: string, codes: list<string>}> */
    private const GROUPS = [
        'caries' => [
            'label' => 'Caries y restauración',
            'codes' => [
                'lesion_caries', 'restauracion_definitiva', 'restauracion_temporal', 'sellantes',
                'fosas_fisuras_profundas', 'superficie_desgastada', 'defectos_desarrollo_esmalte',
            ],
        ],
        'pulpa' => [
            'label' => 'Pulpa y endodoncia',
            'codes' => ['tratamiento_conductos', 'pulpotomia', 'remanente_radicular', 'espigo_munon'],
        ],
        'ausencias' => [
            'label' => 'Ausencias y prótesis',
            'codes' => [
                'pieza_ausente', 'extraccion_indicada', 'edentulo_total', 'implante_dental',
                'corona', 'corona_temporal', 'protesis_parcial_fija', 'protesis_completa', 'protesis_parcial_removible',
            ],
        ],
        'ortodoncia' => [
            'label' => 'Ortodoncia y posición',
            'codes' => [
                'diastema', 'giroversion', 'posicion_anormal', 'pieza_ectopica', 'pieza_en_erupcion',
                'pieza_extruida', 'pieza_intruida', 'pieza_supernumeraria', 'transposicion', 'impactacion',
                'pieza_en_clavija', 'aparato_ortodontico_fijo', 'aparato_ortodontico_removible',
                'macrodoncia', 'microdoncia', 'fusion', 'geminacion',
            ],
        ],
        'otros' => [
            'label' => 'Otros',
            'codes' => ['fractura', 'movilidad_patologica'],
        ],
    ];

    /** @return array<string, string> clave => etiqueta, empezando por «todos». */
    public static function tabs(): array
    {
        return ['todos' => 'Todos'] + array_map(
            fn (array $group) => $group['label'],
            self::GROUPS,
        );
    }

    /** @return list<string> */
    public static function codes(string $key): array
    {
        return self::GROUPS[$key]['codes'] ?? [];
    }

    /** Área de un hallazgo; los que no están clasificados caen en «otros». */
    public static function keyFor(string $code): string
    {
        foreach (self::GROUPS as $key => $group) {
            if (in_array($code, $group['codes'], true)) {
                return $key;
            }
        }

        return 'otros';
    }
}

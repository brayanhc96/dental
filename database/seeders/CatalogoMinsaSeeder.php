<?php

namespace Database\Seeders;

use App\Models\MinsaFinding;
use App\Support\MinsaCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use RuntimeException;

class CatalogoMinsaSeeder extends Seeder
{
    public function run(): void
    {
        $path = database_path('data/minsa_hallazgos.json');

        if (! File::isFile($path)) {
            throw new RuntimeException("Missing catalog source: {$path}");
        }

        $payload = json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR);
        $hallazgos = $payload['hallazgos'] ?? [];

        if (count($hallazgos) !== 38) {
            throw new RuntimeException('Expected 38 NTS hallazgos in minsa_hallazgos.json, got '.count($hallazgos));
        }

        foreach ($hallazgos as $index => $row) {
            MinsaFinding::query()->updateOrCreate(
                ['code' => $row['id']],
                [
                    'numeral' => $row['numeral'] ?? null,
                    'name' => $row['nombre'],
                    'abbreviations' => $row['sigla'] ?? [],
                    'marking_type' => $row['tipo_marcado'],
                    'color_rule' => $row['color_regla'],
                    'location' => $row['ubicacion'] ?? '',
                    'drawing' => $row['dibujo'] ?? '',
                    'notes' => $row['notas'] !== '' ? $row['notas'] : null,
                    'page' => isset($row['pagina']) ? (int) (is_array($row['pagina']) ? $row['pagina'][0] : $row['pagina']) : null,
                    'requires_variant' => $row['requiere_variante'] ?? null,
                    'is_custom' => false,
                    'is_active' => true,
                    'sort_order' => $index + 1,
                ],
            );
        }

        MinsaFinding::query()->updateOrCreate(
            ['code' => 'extraccion_indicada'],
            [
                'numeral' => null,
                'name' => 'Extracción indicada',
                'abbreviations' => ['EX'],
                'marking_type' => 'pieza_grafico+recuadro',
                'color_rule' => 'siempre_rojo',
                'location' => '—',
                'drawing' => 'Sin dibujo en la pieza (no es hallazgo NTS 188); solo sigla EX en el recuadro.',
                'notes' => 'Convención propia de la clínica (fuera de la NTS).',
                'page' => null,
                'requires_variant' => null,
                'is_custom' => true,
                'is_active' => true,
                'sort_order' => 39,
            ],
        );

        MinsaCatalog::clear();
    }
}

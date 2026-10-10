<?php

use App\Models\MinsaFinding;
use Database\Seeders\CatalogoMinsaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('catalogo minsa carga 38 hallazgos nts y extraccion indicada', function () {
    $this->seed(CatalogoMinsaSeeder::class);

    expect(MinsaFinding::query()->count())->toBe(39)
        ->and(MinsaFinding::query()->where('is_custom', false)->count())->toBe(38)
        ->and(MinsaFinding::query()->where('is_custom', true)->pluck('code'))->toContain('extraccion_indicada');

    $caries = MinsaFinding::query()->where('code', 'lesion_caries')->first();

    expect($caries)->not->toBeNull()
        ->and($caries->numeral)->toBe('6.1.16')
        ->and($caries->abbreviations)->toContain('CE');
});

<?php

use App\Services\PeriodontogramService;
use App\Support\PeriodontalChart;
use App\Support\PeriodontalIndices;

test('índices: denominador 6 × piezas presentes e ignora piezas ausentes', function () {
    $result = PeriodontalIndices::compute([16 => true, 17 => false, 11 => true], [
        ['tooth_number' => 16, 'probing_depth_mm' => 4, 'gingival_margin_mm' => 2, 'bleeding' => true, 'plaque' => false],
        ['tooth_number' => 16, 'probing_depth_mm' => 2, 'gingival_margin_mm' => null, 'bleeding' => false, 'plaque' => true],
        ['tooth_number' => 17, 'probing_depth_mm' => 8, 'gingival_margin_mm' => 0, 'bleeding' => true, 'plaque' => true, 'suppuration' => true],
        ['tooth_number' => 11, 'probing_depth_mm' => null, 'gingival_margin_mm' => null, 'bleeding' => true, 'plaque' => false, 'suppuration' => true],
    ]);

    expect($result['present_teeth'])->toBe(2)
        ->and($result['total_sites'])->toBe(12)
        ->and($result['measured_sites'])->toBe(2)
        ->and($result['bop_pct'])->toEqual(16.7)
        ->and($result['pi_pct'])->toEqual(8.3)
        ->and($result['suppuration_sites'])->toBe(1)
        ->and($result['sites_4mm'])->toBe(1)
        ->and($result['deep_teeth_5mm'])->toBe(0)
        ->and($result['cal_mean_mm'])->toEqual(6.0);
});

test('índices: sin piezas presentes devuelve ceros y NIC nulo', function () {
    $result = PeriodontalIndices::compute([], []);

    expect($result['bop_pct'])->toEqual(0.0)
        ->and($result['pi_pct'])->toEqual(0.0)
        ->and($result['cal_mean_mm'])->toBeNull()
        ->and($result['total_sites'])->toBe(0);
});

test('orden de sitios en pantalla: distal a mesial hacia la línea media', function () {
    expect(PeriodontogramService::displaySites(16, 'buccal'))->toBe(['DV', 'V', 'MV'])
        ->and(PeriodontogramService::displaySites(26, 'buccal'))->toBe(['MV', 'V', 'DV'])
        ->and(PeriodontogramService::displaySites(36, 'lingual'))->toBe(['ML', 'L', 'DL'])
        ->and(PeriodontogramService::displaySites(46, 'lingual'))->toBe(['DL', 'L', 'ML'])
        ->and(PeriodontogramService::teeth())->toHaveCount(32);
});

test('gráfico superior: margen y fondo de bolsa hacia arriba, cortes y piezas ausentes', function () {
    $grid = [
        16 => ['tooth' => ['is_present' => true], 'sites' => [
            'DV' => ['probing_depth_mm' => 3, 'gingival_margin_mm' => 0],
            'V' => ['probing_depth_mm' => 4, 'gingival_margin_mm' => 0],
            'MV' => ['probing_depth_mm' => null, 'gingival_margin_mm' => null],
        ]],
        15 => ['tooth' => ['is_present' => false], 'sites' => []],
    ];

    $chart = PeriodontalChart::build([16, 15], $grid, 'buccal', true);

    expect($chart['width'])->toBe(60)
        ->and($chart['height'])->toBe(80)
        ->and($chart['baseline'])->toEqual(60)
        ->and($chart['absent'])->toBe([30])
        ->and($chart['margin'])->toBe(['5,60 15,60'])
        ->and($chart['pocket'])->toBe(['5,48 15,44'])
        ->and($chart['compare'])->toBe([]);
});

test('gráfico inferior: lo apical va hacia abajo y un punto aislado se dibuja como trazo', function () {
    $grid = [
        46 => ['tooth' => ['is_present' => true], 'sites' => [
            'DV' => ['probing_depth_mm' => 2, 'gingival_margin_mm' => -1],
        ]],
    ];
    $compare = [
        46 => ['tooth' => ['is_present' => true], 'sites' => [
            'DV' => ['probing_depth_mm' => 4, 'gingival_margin_mm' => 0],
        ]],
    ];

    $chart = PeriodontalChart::build([46], $grid, 'buccal', false, $compare);

    expect($chart['baseline'])->toEqual(20)
        ->and($chart['margin'])->toBe(['2,16 8,16'])
        ->and($chart['pocket'])->toBe(['2,24 8,24'])
        ->and($chart['compare'])->toBe(['2,36 8,36']);
});

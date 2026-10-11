<?php

use App\Enums\Dentition;
use App\Models\OdontogramFinding;
use App\Support\OdontogramCanvas;

test('la forma de la pieza sigue su posición FDI', function () {
    expect(OdontogramCanvas::type(11))->toBe('incisor')
        ->and(OdontogramCanvas::type(13))->toBe('canine')
        ->and(OdontogramCanvas::type(14))->toBe('premolar')
        ->and(OdontogramCanvas::type(16))->toBe('molar')
        ->and(OdontogramCanvas::type(51))->toBe('incisor')
        ->and(OdontogramCanvas::type(54))->toBe('molar');
});

test('la arcada, la dentición temporal y la cara mesial se leen del número FDI', function () {
    expect(OdontogramCanvas::archOf(16))->toBe('upper')
        ->and(OdontogramCanvas::archOf(36))->toBe('lower')
        ->and(OdontogramCanvas::archOf(55))->toBe('upper')
        ->and(OdontogramCanvas::isDeciduous(54))->toBeTrue()
        ->and(OdontogramCanvas::isDeciduous(24))->toBeFalse()
        ->and(OdontogramCanvas::mesialOnRight(11))->toBeTrue()
        ->and(OdontogramCanvas::mesialOnRight(21))->toBeFalse();
});

test('la geometría cambia raíces y contorno según el tipo de pieza', function () {
    $molar = OdontogramCanvas::geometry(16);
    $canine = OdontogramCanvas::geometry(13);
    $incisor = OdontogramCanvas::geometry(11);

    expect($molar['roots'])->toHaveCount(2)
        ->and($canine['roots'])->toHaveCount(1)
        ->and($incisor['roots'])->toHaveCount(1)
        ->and(array_keys($molar['faces']))->toBe(['V', 'L', 'O', 'M', 'D'])
        ->and($canine['outline'])->not->toBe($molar['outline'])
        ->and($molar['deciduous'])->toBeFalse()
        ->and(OdontogramCanvas::geometry(64)['deciduous'])->toBeTrue()
        ->and(OdontogramCanvas::geometry(16)['faces']['M'])->toBe(OdontogramCanvas::geometry(26)['faces']['D']);
});

test('las filas siguen la dentición y la línea media separa cuadrantes', function () {
    $adult = OdontogramCanvas::rows(Dentition::Adult, []);

    expect($adult)->toHaveCount(2)
        ->and($adult[0]['cells'])->toHaveCount(16)
        ->and($adult[0]['half'])->toBe(8)
        ->and($adult[0]['width'])->toBe(16 * 48 + 12)
        ->and($adult[0]['cells'][8]['x'])->toBe(8 * 48 + 12)
        ->and(OdontogramCanvas::rows(Dentition::Mixed, []))->toHaveCount(4);
});

test('un puente se dibuja entre los extremos a nivel de los ápices', function () {
    $rows = OdontogramCanvas::rows(Dentition::Adult, [[
        'kind' => 'bridge', 'group' => 'range', 'condition' => 'good', 'from' => 16, 'to' => 14, 'arch' => null,
    ]]);

    $overlay = $rows[0]['overlays'][0] ?? null;

    expect($rows[0]['overlays'])->toHaveCount(1)
        ->and($overlay['x1'])->toBe(2 * 48 + 24.0)
        ->and($overlay['x2'])->toBe(4 * 48 + 24.0)
        ->and($overlay['y'])->toBe(44);
});

test('un hallazgo de arcada ocupa la fila de su arcada, en la altura de la corona', function () {
    $rows = OdontogramCanvas::rows(Dentition::Adult, [[
        'kind' => 'edentulous', 'group' => 'arch', 'condition' => 'good', 'from' => null, 'to' => null, 'arch' => 'lower',
    ]]);

    expect($rows[0]['overlays'])->toBe([])
        ->and($rows[1]['overlays'])->toHaveCount(1)
        ->and($rows[1]['overlays'][0]['y'])->toBe(30);
});

test('en la mixta una arcada se dibuja en la permanente y en la temporal de esa arcada', function () {
    $rows = OdontogramCanvas::rows(Dentition::Mixed, [[
        'kind' => 'edentulous', 'group' => 'arch', 'condition' => 'good', 'from' => null, 'to' => null, 'arch' => 'lower',
    ]]);

    expect($rows[0]['overlays'])->toBe([])
        ->and($rows[1]['overlays'])->toBe([])
        ->and($rows[2]['overlays'])->toHaveCount(1)
        ->and($rows[3]['overlays'])->toHaveCount(1);
});

test('la pintura colorea caras, figuras, siglas y anillo según la condición', function () {
    $caries = (new OdontogramFinding)->forceFill([
        'finding_code' => 'lesion_caries', 'origin' => 'surface', 'condition' => 'bad',
        'tooth' => 16, 'surfaces' => ['O', 'M'], 'abbreviation' => 'CE',
    ]);
    $fracture = (new OdontogramFinding)->forceFill([
        'finding_code' => 'fractura', 'origin' => 'tooth', 'condition' => 'bad', 'tooth' => 16,
    ]);
    $geminacion = (new OdontogramFinding)->forceFill([
        'finding_code' => 'geminacion', 'origin' => 'tooth', 'condition' => 'good', 'tooth' => 11,
    ]);

    $paint = OdontogramCanvas::paint([$caries, $fracture, $geminacion]);

    expect($paint['teeth'][16]['faces'])->toHaveKeys(['O', 'M'])
        ->and($paint['teeth'][16]['faces']['O'])->toBe(['condition' => 'bad', 'style' => 'fill'])
        ->and($paint['teeth'][16]['siglas'])->toBe([['text' => 'CE', 'condition' => 'bad']])
        ->and($paint['teeth'][16]['symbols'])->toBe([['kind' => 'fracture', 'condition' => 'bad']])
        ->and($paint['teeth'][16]['count'])->toBe(2)
        ->and($paint['teeth'][11]['ring'])->toBe('good');
});

test('la fusión abarca dos piezas: un óvalo sobre cada número, sin dibujar en la corona', function () {
    $fusion = (new OdontogramFinding)->forceFill([
        'finding_code' => 'fusion', 'origin' => 'between', 'condition' => 'good', 'tooth' => 11, 'tooth_to' => 12,
    ]);

    $paint = OdontogramCanvas::paint([$fusion]);
    $overlay = OdontogramCanvas::rows(Dentition::Adult, $paint['spans'])[0]['overlays'][0];

    expect($paint['spans'][0]['kind'])->toBe('fusion')
        ->and($paint['teeth'][11]['symbols'])->toBe([])
        ->and($overlay['x2'] - $overlay['x1'])->toBe((float) OdontogramCanvas::CELL)
        ->and($overlay['y'])->toBe(29);
});

test('sellantes dibuja fisuras y la restauración temporal conserva su contorno', function () {
    $sealant = (new OdontogramFinding)->forceFill([
        'finding_code' => 'sellantes', 'origin' => 'surface', 'condition' => 'good', 'tooth' => 16, 'surfaces' => ['O'],
    ]);
    $temporary = (new OdontogramFinding)->forceFill([
        'finding_code' => 'restauracion_temporal', 'origin' => 'surface', 'condition' => 'bad', 'tooth' => 16, 'surfaces' => ['M'],
    ]);

    $faces = OdontogramCanvas::paint([$sealant, $temporary])['teeth'][16]['faces'];

    expect($faces['O']['style'])->toBe('fissure')
        ->and($faces['M']['style'])->toBe('outline');
});

test('la giroversión refleja el sentido antihorario en el símbolo', function () {
    $horario = (new OdontogramFinding)->forceFill([
        'finding_code' => 'giroversion', 'origin' => 'tooth', 'condition' => 'good', 'tooth' => 11, 'abbreviation' => 'H',
    ]);
    $anti = (new OdontogramFinding)->forceFill([
        'finding_code' => 'giroversion', 'origin' => 'tooth', 'condition' => 'good', 'tooth' => 12, 'abbreviation' => 'A',
    ]);

    $paint = OdontogramCanvas::paint([$horario, $anti]);

    expect($paint['teeth'][11]['symbols'][0])->toBe(['kind' => 'curve', 'condition' => 'good', 'direction' => 'H'])
        ->and($paint['teeth'][12]['symbols'][0])->toBe(['kind' => 'curve', 'condition' => 'good', 'direction' => 'A']);
});

test('la pieza ausente lleva aspa y la extracción indicada no dibuja figura MINSA', function () {
    $absent = (new OdontogramFinding)->forceFill([
        'finding_code' => 'pieza_ausente', 'origin' => 'tooth', 'condition' => 'good', 'tooth' => 16, 'abbreviation' => 'DAO',
    ]);
    $extraction = (new OdontogramFinding)->forceFill([
        'finding_code' => 'extraccion_indicada', 'origin' => 'tooth', 'condition' => 'bad', 'tooth' => 17,
    ]);

    $paint = OdontogramCanvas::paint([$absent, $extraction]);

    expect($paint['teeth'][16]['symbols'])->toBe([['kind' => 'cross', 'condition' => 'good']])
        ->and($paint['teeth'][17]['symbols'])->toBe([]);
});

test('un diastema o una arcada no pintan piezas: salen como figura', function () {
    $diastema = (new OdontogramFinding)->forceFill([
        'finding_code' => 'diastema', 'origin' => 'between', 'condition' => 'good', 'tooth' => 11, 'tooth_to' => 12,
    ]);

    $paint = OdontogramCanvas::paint([$diastema]);

    expect($paint['spans'])->toHaveCount(1)
        ->and($paint['spans'][0]['kind'])->toBe('diastema')
        ->and($paint['teeth'][11]['count'])->toBe(1)
        ->and($paint['teeth'][11]['faces'])->toBe([]);
});

test('describe y describeFinding explican la pieza y el lugar del hallazgo', function () {
    $surface = (new OdontogramFinding)->forceFill(['origin' => 'surface', 'tooth' => 16, 'surfaces' => ['O', 'M']]);
    $arch = (new OdontogramFinding)->forceFill(['origin' => 'arch', 'arch' => 'lower']);

    expect(OdontogramCanvas::describe(16))->toBe('Molar superior · permanente')
        ->and(OdontogramCanvas::describe(74))->toBe('Molar inferior · temporal')
        ->and(OdontogramCanvas::describeFinding($surface))->toBe('Pieza 16 · caras O, M')
        ->and(OdontogramCanvas::describeFinding($arch))->toBe('Arcada inferior');
});

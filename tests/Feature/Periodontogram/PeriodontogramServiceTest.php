<?php

use App\Enums\Dentition;
use App\Enums\FindingCondition;
use App\Enums\PeriodontogramStatus;
use App\Enums\UserRole;
use App\Exceptions\DomainRuleException;
use App\Models\AuditLog;
use App\Models\Clinic;
use App\Models\OdontogramFinding;
use App\Models\Patient;
use App\Models\PeriodontogramSite;
use App\Models\PeriodontogramSnapshot;
use App\Models\PeriodontogramTooth;
use App\Models\User;
use App\Services\OdontogramService;
use App\Services\PeriodontogramService;
use Database\Seeders\CatalogoMinsaSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->actingAs($this->dentist);

    $this->perio = app(PeriodontogramService::class);
    $this->patient = Patient::factory()->create(['birth_date' => '1990-01-01']);
});

test('abrir examen crea un borrador con 32 piezas y es idempotente', function () {
    $first = $this->perio->openDraft($this->patient);
    $second = $this->perio->openDraft($this->patient);

    expect($second->id)->toBe($first->id)
        ->and($first->status)->toBe(PeriodontogramStatus::Draft)
        ->and($first->recorded_by)->toBe($this->dentist->id)
        ->and($first->teeth()->count())->toBe(32)
        ->and($first->teeth()->where('is_present', false)->count())->toBe(0)
        ->and(PeriodontogramSnapshot::query()->where('patient_id', $this->patient->id)->count())->toBe(1);

    expect(AuditLog::query()->where('action', 'periodontogram.opened')->count())->toBe(1);
});

test('lee ausentes e implantes del odontograma sin modificarlo', function () {
    $this->seed(CatalogoMinsaSeeder::class);
    $charts = app(OdontogramService::class);
    $chart = $charts->openInitial($this->patient, Dentition::Adult);
    $charts->recordFinding($chart, ['finding_code' => 'pieza_ausente', 'tooth' => 17, 'abbreviation' => 'DNE']);
    $charts->recordFinding($chart, ['finding_code' => 'edentulo_total', 'arch' => 'lower']);
    $charts->recordFinding($chart, [
        'finding_code' => 'implante_dental',
        'tooth' => 36,
        'abbreviation' => 'IMP',
        'condition' => FindingCondition::Good,
    ]);

    $findingsBefore = OdontogramFinding::query()->where('odontogram_id', $chart->id)->count();

    $flags = $this->perio->odontogramFlags($this->patient);
    expect($flags['implants'])->toBe([36])
        ->and($flags['missing'])->toContain(17)
        ->and($flags['missing'])->toContain(31)
        ->and($flags['missing'])->toContain(48)
        ->and($flags['missing'])->not->toContain(36)
        ->and($flags['missing'])->not->toContain(16)
        ->and(count($flags['missing']))->toBe(16); // 17 + 15 inferiores (36 es implante)

    $snapshot = $this->perio->openDraft($this->patient);

    $tooth = fn (int $n) => PeriodontogramTooth::query()->where('snapshot_id', $snapshot->id)->where('tooth_number', $n)->first();

    expect($tooth(17)->is_present)->toBeFalse()
        ->and($tooth(16)->is_present)->toBeTrue()
        ->and($tooth(46)->is_present)->toBeFalse()
        ->and($tooth(36)->is_present)->toBeTrue()
        ->and($tooth(36)->is_implant)->toBeTrue();

    expect(OdontogramFinding::query()->where('odontogram_id', $chart->id)->count())->toBe($findingsBefore);
});

test('calcula índices: BoP, placa, sitios ≥ 4 mm y NIC medio', function () {
    $snapshot = $this->perio->openDraft($this->patient);

    // 30 piezas presentes → 180 sitios teóricos.
    $this->perio->updateTooth($snapshot, 18, ['is_present' => false]);
    $this->perio->updateTooth($snapshot, 28, ['is_present' => false]);

    $this->perio->updateSite($snapshot, 16, 'MV', ['probing_depth_mm' => 5, 'gingival_margin_mm' => 1, 'bleeding' => true, 'plaque' => true]);
    $this->perio->updateSite($snapshot, 16, 'V', ['probing_depth_mm' => 4, 'gingival_margin_mm' => -1, 'bleeding' => true]);
    $this->perio->updateSite($snapshot, 11, 'V', ['probing_depth_mm' => 2, 'gingival_margin_mm' => 0, 'suppuration' => true]);
    $this->perio->updateSite($snapshot, 46, 'DL', ['probing_depth_mm' => 6]);

    $indices = $this->perio->indices($snapshot);

    expect($indices['present_teeth'])->toBe(30)
        ->and($indices['total_sites'])->toBe(180)
        ->and($indices['measured_sites'])->toBe(4)
        ->and($indices['bop_pct'])->toEqual(1.1)   // 2/180
        ->and($indices['pi_pct'])->toEqual(0.6)    // 1/180
        ->and($indices['suppuration_sites'])->toBe(1)
        ->and($indices['sites_4mm'])->toBe(3)
        ->and($indices['deep_teeth_5mm'])->toBe(2) // 16 y 46
        ->and($indices['cal_mean_mm'])->toEqual(3.67); // (6 + 3 + 2) / 3
});

test('el NIC se calcula como PS + MG', function () {
    $snapshot = $this->perio->openDraft($this->patient);
    $site = $this->perio->updateSite($snapshot, 21, 'ML', ['probing_depth_mm' => 3, 'gingival_margin_mm' => 2]);

    expect($site->cal())->toBe(5);

    $grid = $this->perio->grid($snapshot);
    expect($grid[21]['sites']['ML']['cal'])->toBe(5)
        ->and($grid[21]['sites']['MV']['cal'])->toBeNull();
});

test('valida rangos, sitio y pieza', function (int $tooth, string $site, array $data) {
    $snapshot = $this->perio->openDraft($this->patient);

    expect(fn () => $this->perio->updateSite($snapshot, $tooth, $site, $data))
        ->toThrow(ValidationException::class);
})->with([
    'PS mayor a 15' => [16, 'MV', ['probing_depth_mm' => 20]],
    'PS negativa' => [16, 'MV', ['probing_depth_mm' => -1]],
    'MG menor a -5' => [16, 'MV', ['gingival_margin_mm' => -6]],
    'MG mayor a 10' => [16, 'MV', ['gingival_margin_mm' => 11]],
    'sitio inválido' => [16, 'XX', ['probing_depth_mm' => 3]],
    'pieza decidua' => [55, 'MV', ['probing_depth_mm' => 3]],
]);

test('valida movilidad, furca y pronóstico de la pieza', function () {
    $snapshot = $this->perio->openDraft($this->patient);

    expect(fn () => $this->perio->updateTooth($snapshot, 16, ['mobility' => 4]))->toThrow(ValidationException::class)
        ->and(fn () => $this->perio->updateTooth($snapshot, 16, ['furcation_buccal' => 'IV']))->toThrow(ValidationException::class)
        ->and(fn () => $this->perio->updateTooth($snapshot, 16, ['prognosis' => 'excelente']))->toThrow(ValidationException::class);

    $row = $this->perio->updateTooth($snapshot, 16, ['mobility' => '2', 'furcation_buccal' => 'II', 'prognosis' => 'fair', 'keratinized_gingiva_mm' => '3']);

    expect($row->mobility)->toBe(2)
        ->and($row->furcation_buccal)->toBe('II')
        ->and($row->keratinized_gingiva_mm)->toBe(3);
});

test('una pieza ausente no acepta datos de sondaje', function () {
    $snapshot = $this->perio->openDraft($this->patient);
    $this->perio->updateTooth($snapshot, 26, ['is_present' => false]);

    expect(fn () => $this->perio->updateSite($snapshot, 26, 'MV', ['probing_depth_mm' => 3]))
        ->toThrow(DomainRuleException::class, 'La pieza 26 está marcada como ausente.');
});

test('marcar implante deja la pieza presente; marcar ausente quita el implante', function () {
    $snapshot = $this->perio->openDraft($this->patient);

    $this->perio->updateTooth($snapshot, 26, ['is_present' => false]);
    $row = $this->perio->updateTooth($snapshot, 26, ['is_implant' => true]);
    expect($row->is_present)->toBeTrue()->and($row->is_implant)->toBeTrue();

    $row = $this->perio->updateTooth($snapshot, 26, ['is_present' => false]);
    expect($row->is_present)->toBeFalse()->and($row->is_implant)->toBeFalse();
});

test('alternar sangrado invierte la marca del sitio', function () {
    $snapshot = $this->perio->openDraft($this->patient);

    expect($this->perio->toggleSiteFlag($snapshot, 14, 'v', 'bleeding')->bleeding)->toBeTrue()
        ->and($this->perio->toggleSiteFlag($snapshot, 14, 'V', 'bleeding')->bleeding)->toBeFalse()
        ->and(PeriodontogramSite::query()->where('snapshot_id', $snapshot->id)->count())->toBe(1);
});

test('cerrar exige al menos una profundidad y congela los índices', function () {
    $snapshot = $this->perio->openDraft($this->patient);

    expect(fn () => $this->perio->close($snapshot))
        ->toThrow(DomainRuleException::class, 'Registra al menos una profundidad de sondaje antes de cerrar el examen.');

    $this->perio->updateSite($snapshot, 16, 'MV', ['probing_depth_mm' => 4, 'bleeding' => true]);
    $closed = $this->perio->close($snapshot, '  Control en 3 meses  ');

    expect($closed->status)->toBe(PeriodontogramStatus::Closed)
        ->and($closed->draft_marker)->toBeNull()
        ->and($closed->closed_by)->toBe($this->dentist->id)
        ->and($closed->notes)->toBe('Control en 3 meses')
        ->and($closed->indices['sites_4mm'])->toBe(1);

    expect(AuditLog::query()->where('action', 'periodontogram.closed')->count())->toBe(1);

    // Un nuevo borrador es posible tras cerrar.
    $next = $this->perio->openDraft($this->patient);
    expect($next->id)->not->toBe($closed->id);
});

test('un examen cerrado no se modifica ni se descarta', function () {
    $snapshot = $this->perio->openDraft($this->patient);
    $this->perio->updateSite($snapshot, 16, 'MV', ['probing_depth_mm' => 3]);
    $closed = $this->perio->close($snapshot);

    expect(fn () => $this->perio->updateSite($closed, 16, 'MV', ['probing_depth_mm' => 5]))
        ->toThrow(DomainRuleException::class, 'El examen está cerrado y no se puede modificar.')
        ->and(fn () => $this->perio->updateTooth($closed, 16, ['mobility' => 1]))->toThrow(DomainRuleException::class)
        ->and(fn () => $this->perio->updateNotes($closed, 'x'))->toThrow(DomainRuleException::class)
        ->and(fn () => $this->perio->discard($closed))->toThrow(DomainRuleException::class)
        ->and(fn () => $this->perio->close($closed))->toThrow(DomainRuleException::class);

    expect(PeriodontogramSite::query()->where('snapshot_id', $closed->id)->value('probing_depth_mm'))->toBe(3);
});

test('descartar borra el borrador con sus piezas y sitios', function () {
    $snapshot = $this->perio->openDraft($this->patient);
    $this->perio->updateSite($snapshot, 16, 'MV', ['probing_depth_mm' => 3]);

    $this->perio->discard($snapshot);

    expect(PeriodontogramSnapshot::query()->whereKey($snapshot->id)->exists())->toBeFalse()
        ->and(PeriodontogramTooth::query()->where('snapshot_id', $snapshot->id)->count())->toBe(0)
        ->and(PeriodontogramSite::query()->where('snapshot_id', $snapshot->id)->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'periodontogram.discarded')->count())->toBe(1);
});

test('compara dos exámenes: diferencias de índices y sitios que cambian', function () {
    $first = $this->perio->openDraft($this->patient);
    $this->perio->updateSite($first, 16, 'MV', ['probing_depth_mm' => 3, 'bleeding' => true]);
    $this->perio->updateSite($first, 26, 'V', ['probing_depth_mm' => 6]);
    $this->perio->updateSite($first, 11, 'V', ['probing_depth_mm' => 2]);
    $first = $this->perio->close($first);

    $second = $this->perio->openDraft($this->patient);
    $this->perio->updateSite($second, 16, 'MV', ['probing_depth_mm' => 5]);
    $this->perio->updateSite($second, 26, 'V', ['probing_depth_mm' => 4]);
    $this->perio->updateSite($second, 11, 'V', ['probing_depth_mm' => 2]);

    $result = $this->perio->compare($first, $second);

    expect($result['worsened'])->toBe([['tooth' => 16, 'site' => 'MV', 'from' => 3, 'to' => 5, 'delta' => 2]])
        ->and($result['improved'])->toBe([['tooth' => 26, 'site' => 'V', 'from' => 6, 'to' => 4, 'delta' => -2]])
        ->and($result['indices']['sites_4mm']['from'])->toBe(1)
        ->and($result['indices']['sites_4mm']['to'])->toBe(2)
        ->and($result['indices']['sites_4mm']['delta'])->toEqual(1)
        ->and($result['indices']['bop_pct']['delta'])->toBeLessThan(0);
});

test('no compara exámenes de pacientes distintos', function () {
    $a = $this->perio->openDraft($this->patient);
    $b = $this->perio->openDraft(Patient::factory()->create(['birth_date' => '1985-05-05']));

    expect(fn () => $this->perio->compare($a, $b))
        ->toThrow(DomainRuleException::class, 'Solo se comparan exámenes del mismo paciente.');
});

test('el asistente puede leer pero no registrar', function () {
    $snapshot = $this->perio->openDraft($this->patient);

    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);
    $this->actingAs($assistant);

    expect($assistant->can('view', $snapshot))->toBeTrue()
        ->and($assistant->can('viewPeriodontogram', $this->patient))->toBeTrue()
        ->and(fn () => $this->perio->openDraft($this->patient))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->perio->updateSite($snapshot, 16, 'MV', ['probing_depth_mm' => 3]))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->perio->discard($snapshot))->toThrow(AuthorizationException::class);
});

test('recepción no ve el periodontograma', function () {
    $snapshot = $this->perio->openDraft($this->patient);

    $reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);

    expect($reception->can('view', $snapshot))->toBeFalse()
        ->and($reception->can('viewPeriodontogram', $this->patient))->toBeFalse();
});

test('los exámenes de otra clínica no son visibles', function () {
    $other = Clinic::query()->create(['trade_name' => 'Remota']);
    $foreignPatient = Patient::factory()->create(['clinic_id' => $other->id]);
    $foreign = (new PeriodontogramSnapshot)->forceFill([
        'clinic_id' => $other->id,
        'patient_id' => $foreignPatient->id,
        'status' => PeriodontogramStatus::Draft,
        'draft_marker' => 1,
        'recorded_on' => '2026-11-01',
    ]);
    $foreign->save();

    expect(PeriodontogramSnapshot::query()->find($foreign->id))->toBeNull()
        ->and(PeriodontogramSnapshot::query()->count())->toBe(0);

    $own = $this->perio->openDraft($this->patient);
    expect((int) $own->clinic_id)->toBe((int) $this->dentist->clinic_id)
        ->and((int) $own->clinic_id)->not->toBe((int) $other->id);
});

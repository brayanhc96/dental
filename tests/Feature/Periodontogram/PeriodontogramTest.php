<?php

use App\Enums\Dentition;
use App\Enums\FindingCondition;
use App\Enums\PerioFurcation;
use App\Enums\PerioPrognosis;
use App\Enums\PerioSnapshotStatus;
use App\Enums\UserRole;
use App\Events\PeriodontogramSnapshotClosed;
use App\Models\AuditLog;
use App\Models\Clinic;
use App\Models\Patient;
use App\Models\PeriodontogramSite;
use App\Models\PeriodontogramSnapshot;
use App\Models\PeriodontogramTooth;
use App\Models\User;
use App\Services\OdontogramService;
use App\Services\PeriodontogramService;
use Database\Seeders\CatalogoMinsaSeeder;
use Database\Seeders\Permissions\PeriodontogramPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(PeriodontogramPermissionsSeeder::class);

    $this->dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->actingAs($this->dentist);
    $this->perio = app(PeriodontogramService::class);
    $this->patient = Patient::factory()->create();
});

/** Cierra una sesión con un closed_at concreto (para probar el historial por día). */
function closeAt(PeriodontogramSnapshot $snapshot, string $utc): PeriodontogramSnapshot
{
    app(PeriodontogramService::class)->close($snapshot, auth()->user());
    $snapshot->forceFill(['closed_at' => $utc])->save();

    return $snapshot->fresh();
}

test('abrir borrador crea las 32 piezas permanentes y es idempotente', function () {
    [$draft, $created] = $this->perio->openDraft($this->patient, $this->dentist);

    expect($created)->toBeTrue()
        ->and($draft->status)->toBe(PerioSnapshotStatus::Draft)
        ->and($draft->teeth()->count())->toBe(32)
        ->and($draft->teeth()->pluck('tooth_number')->sort()->values()->all())->toBe(PeriodontogramService::teeth())
        ->and($draft->sites()->count())->toBe(0);

    [$again, $createdAgain] = $this->perio->openDraft($this->patient, $this->dentist);
    expect($createdAgain)->toBeFalse()->and($again->id)->toBe($draft->id)
        ->and(PeriodontogramSnapshot::query()->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'periodontogram.draft_opened')->count())->toBe(1);
});

test('la base de datos impide un segundo borrador para el mismo paciente', function () {
    $this->perio->openDraft($this->patient, $this->dentist);

    expect(fn () => PeriodontogramSnapshot::query()->create([
        'patient_id' => $this->patient->id, 'status' => 'draft', 'draft_marker' => 1,
        'recorded_at' => now(), 'recorded_by' => $this->dentist->id,
    ]))->toThrow(QueryException::class);
});

test('el borrador lee ausentes e implantes del odontograma MINSA sin modificarlo', function () {
    $this->seed(CatalogoMinsaSeeder::class);
    $odonto = app(OdontogramService::class);
    $chart = $odonto->openInitial($this->patient, Dentition::Adult);
    $odonto->recordFinding($chart, ['finding_code' => 'pieza_ausente', 'tooth' => 36, 'abbreviation' => 'DEX']);
    $odonto->recordFinding($chart, ['finding_code' => 'implante_dental', 'tooth' => 46, 'abbreviation' => 'IMP', 'condition' => FindingCondition::Good]);
    $before = $chart->findings()->count();

    [$draft] = $this->perio->openDraft($this->patient, $this->dentist);
    $teeth = $draft->teeth()->get()->keyBy('tooth_number');

    expect($teeth[36]->is_present)->toBeFalse()
        ->and($teeth[46]->is_present)->toBeTrue()
        ->and($teeth[46]->is_implant)->toBeTrue()
        ->and($teeth[11]->is_present)->toBeTrue()
        ->and($teeth[11]->is_implant)->toBeFalse()
        ->and($chart->findings()->count())->toBe($before);
});

test('el borrador recorre todas las versiones del odontograma (las evoluciones empiezan vacías)', function () {
    $this->seed(CatalogoMinsaSeeder::class);
    $odonto = app(OdontogramService::class);
    $initial = $odonto->openInitial($this->patient, Dentition::Adult);
    $odonto->recordFinding($initial, ['finding_code' => 'pieza_ausente', 'tooth' => 36, 'abbreviation' => 'DEX']);
    $odonto->recordFinding($initial, ['finding_code' => 'implante_dental', 'tooth' => 24, 'abbreviation' => 'IMP', 'condition' => FindingCondition::Good]);
    $evolution = $odonto->evolve($initial);
    // En la evolución: 36 recibe implante y 24 queda ausente (gana el hallazgo más reciente).
    $odonto->recordFinding($evolution, ['finding_code' => 'implante_dental', 'tooth' => 36, 'abbreviation' => 'IMP', 'condition' => FindingCondition::Good]);
    $odonto->recordFinding($evolution, ['finding_code' => 'pieza_ausente', 'tooth' => 24, 'abbreviation' => 'DAO']);
    $odonto->recordFinding($evolution, ['finding_code' => 'pieza_ausente', 'tooth' => 17, 'abbreviation' => 'DEX']);

    [$draft] = $this->perio->openDraft($this->patient, $this->dentist);
    $teeth = $draft->teeth()->get()->keyBy('tooth_number');

    expect($teeth[36]->is_present)->toBeTrue()->and($teeth[36]->is_implant)->toBeTrue()
        ->and($teeth[24]->is_present)->toBeFalse()->and($teeth[24]->is_implant)->toBeFalse()
        ->and($teeth[17]->is_present)->toBeFalse();
});

test('una pieza ausente no admite sondaje ni métricas, salvo volver a marcarla presente', function () {
    [$draft] = $this->perio->openDraft($this->patient, $this->dentist);
    $this->perio->updateTooth($draft, 37, ['is_present' => false]);

    expect(fn () => $this->perio->updateSite($draft, 37, 'MV', ['probing_depth_mm' => 3]))->toThrow(ValidationException::class, 'ausente')
        ->and(fn () => $this->perio->updateTooth($draft, 37, ['mobility' => 1]))->toThrow(ValidationException::class, 'ausente');

    $this->perio->updateTooth($draft, 37, ['is_implant' => true]);
    $this->perio->updateTooth($draft, 37, ['is_present' => true]);
    $this->perio->updateSite($draft, 37, 'MV', ['probing_depth_mm' => 3]);

    expect(PeriodontogramSite::query()->where('tooth_number', 37)->value('probing_depth_mm'))->toBe(3);
});

test('índices SEPA: denominador 6 × piezas presentes, CAL = sondaje + margen y bolsas por pieza', function () {
    [$draft] = $this->perio->openDraft($this->patient, $this->dentist);
    // Una pieza con datos que luego se marca ausente no cuenta.
    $this->perio->updateSite($draft, 18, 'MV', ['probing_depth_mm' => 9, 'gingival_margin_mm' => 3, 'bleeding_on_probing' => true]);
    // 2 piezas ausentes → 30 presentes → 180 sitios teóricos.
    $this->perio->updateTooth($draft, 18, ['is_present' => false]);
    $this->perio->updateTooth($draft, 28, ['is_present' => false]);

    $this->perio->updateSite($draft, 16, 'MV', ['probing_depth_mm' => 6, 'gingival_margin_mm' => 2, 'bleeding_on_probing' => true, 'plaque' => true]);
    $this->perio->updateSite($draft, 16, 'V', ['probing_depth_mm' => 5, 'gingival_margin_mm' => 1, 'bleeding_on_probing' => true]);
    $this->perio->updateSite($draft, 26, 'DL', ['probing_depth_mm' => 3, 'gingival_margin_mm' => -1, 'plaque' => true]);
    $this->perio->updateSite($draft, 31, 'L', ['probing_depth_mm' => 2]); // sin margen: no suma CAL

    $indices = $this->perio->indices($draft->fresh());

    expect($indices['bop_pct'])->toBe(round(100 * 2 / 180, 2))
        ->and($indices['pi_pct'])->toBe(round(100 * 2 / 180, 2))
        ->and($indices['cal_mean_mm'])->toBe(round((8 + 6 + 2) / 180, 2))
        ->and($indices['deep_pockets_count'])->toBe(1);
});

test('sin piezas presentes los índices son cero', function () {
    $teeth = collect([new PeriodontogramTooth(['tooth_number' => 11, 'is_present' => false])]);
    $teeth[0]->setRelation('sites', collect());

    expect(PeriodontogramService::computeIndices($teeth))->toBe(['bop_pct' => 0.0, 'pi_pct' => 0.0, 'cal_mean_mm' => 0.0, 'deep_pockets_count' => 0]);
});

test('los sitios se crean solo al registrar un valor y el parche es parcial', function () {
    [$draft] = $this->perio->openDraft($this->patient, $this->dentist);

    $this->perio->updateSite($draft, 21, 'ML', ['probing_depth_mm' => 4]);
    $this->perio->updateSite($draft, 21, 'ML', ['bleeding_on_probing' => true]);

    $site = PeriodontogramSite::query()->sole();
    expect($site->probing_depth_mm)->toBe(4)
        ->and($site->bleeding_on_probing)->toBeTrue()
        ->and($site->plaque)->toBeFalse()
        ->and($site->tooth_id)->toBe($draft->teeth()->where('tooth_number', 21)->value('id'));
});

test('valida rangos, códigos de sitio y piezas', function (string $kind, array $args, string $error) {
    [$draft] = $this->perio->openDraft($this->patient, $this->dentist);

    expect(fn () => $kind === 'site'
        ? $this->perio->updateSite($draft, ...$args)
        : $this->perio->updateTooth($draft, ...$args))->toThrow(ValidationException::class, $error);
})->with([
    'sondaje > 15' => ['site', [11, 'MV', ['probing_depth_mm' => 16]], 'sondaje'],
    'margen < -5' => ['site', [11, 'MV', ['gingival_margin_mm' => -6]], 'margen gingival'],
    'sitio inválido' => ['site', [11, 'XX', ['probing_depth_mm' => 2]], 'Sitio de sondaje no válido'],
    'pieza temporal' => ['site', [55, 'MV', ['probing_depth_mm' => 2]], 'no forma parte'],
    'movilidad 4' => ['tooth', [11, ['mobility' => 4]], 'movilidad'],
    'pronóstico raro' => ['tooth', [11, ['prognosis' => 'excelente']], 'pronóstico'],
    'furca IV' => ['tooth', [11, ['furcation_buccal' => 'IV']], 'furca vestibular'],
    'encía 21 mm' => ['tooth', [11, ['keratinized_gingiva_mm' => 21]], 'anchura de encía'],
]);

test('métricas por pieza: movilidad, pronóstico, furcas, encía e implante', function () {
    [$draft] = $this->perio->openDraft($this->patient, $this->dentist);

    $tooth = $this->perio->updateTooth($draft, 36, [
        'mobility' => 2, 'prognosis' => 'poor', 'furcation_buccal' => 'II', 'furcation_lingual' => '0',
        'keratinized_gingiva_mm' => 3, 'is_implant' => true,
    ]);

    expect($tooth->fresh())
        ->mobility->toBe(2)
        ->prognosis->toBe(PerioPrognosis::Poor)
        ->furcation_buccal->toBe(PerioFurcation::Two)
        ->furcation_lingual->toBe(PerioFurcation::None)
        ->keratinized_gingiva_mm->toBe(3)
        ->is_implant->toBeTrue();
});

test('cerrar congela los índices, emite el evento y la sesión queda inmutable', function () {
    Event::fake([PeriodontogramSnapshotClosed::class]);
    [$draft] = $this->perio->openDraft($this->patient, $this->dentist);
    $this->perio->updateSite($draft, 11, 'V', ['probing_depth_mm' => 7, 'bleeding_on_probing' => true]);

    $closed = $this->perio->close($draft, $this->dentist, '  Control a 3 meses  ');

    expect($closed->status)->toBe(PerioSnapshotStatus::Closed)
        ->and($closed->closed_by)->toBe($this->dentist->id)
        ->and($closed->notes)->toBe('Control a 3 meses')
        ->and($closed->indices['deep_pockets_count'])->toBe(1)
        ->and($this->perio->activeDraft($this->patient))->toBeNull();
    Event::assertDispatched(PeriodontogramSnapshotClosed::class, fn ($e) => $e->snapshotId === $closed->id && $e->indices['deep_pockets_count'] === 1);

    expect(fn () => $this->perio->updateSite($closed, 11, 'V', ['probing_depth_mm' => 2]))->toThrow(ValidationException::class, 'cerrada')
        ->and(fn () => $this->perio->updateTooth($closed, 11, ['mobility' => 1]))->toThrow(ValidationException::class, 'cerrada')
        ->and(fn () => $this->perio->close($closed, $this->dentist))->toThrow(ValidationException::class, 'ya está cerrada')
        ->and(fn () => $this->perio->discard($closed))->toThrow(ValidationException::class, 'Solo se puede descartar un borrador');

    // Los índices quedan congelados aunque alguien tocara los sitios por fuera.
    PeriodontogramSite::query()->update(['probing_depth_mm' => 1]);
    expect($this->perio->indices($closed->fresh())['deep_pockets_count'])->toBe(1);

    // Tras cerrar se puede abrir un borrador nuevo.
    [, $created] = $this->perio->openDraft($this->patient, $this->dentist);
    expect($created)->toBeTrue();
});

test('descartar borra el borrador con sus piezas y sitios', function () {
    [$draft] = $this->perio->openDraft($this->patient, $this->dentist);
    $this->perio->updateSite($draft, 11, 'V', ['probing_depth_mm' => 3]);

    $this->perio->discard($draft);

    expect(PeriodontogramSnapshot::query()->count())->toBe(0)
        ->and(PeriodontogramTooth::query()->count())->toBe(0)
        ->and(PeriodontogramSite::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'periodontogram.draft_discarded')->exists())->toBeTrue();
});

test('historial: solo cerradas, una por día de Lima (gana la última) y cuenta sitios sondados', function () {
    [$a] = $this->perio->openDraft($this->patient, $this->dentist);
    $this->perio->updateSite($a, 11, 'V', ['probing_depth_mm' => 3]);
    closeAt($a, '2026-11-02 15:00:00'); // 10:00 Lima, 02/11

    [$b] = $this->perio->openDraft($this->patient, $this->dentist);
    $this->perio->updateSite($b, 11, 'V', ['probing_depth_mm' => 3]);
    $this->perio->updateSite($b, 11, 'MV', ['probing_depth_mm' => 4]);
    $this->perio->updateSite($b, 11, 'DV', ['bleeding_on_probing' => true]); // sin sondaje: no cuenta
    closeAt($b, '2026-11-03 04:00:00'); // 23:00 Lima del 02/11 → mismo día, más tarde

    [$c] = $this->perio->openDraft($this->patient, $this->dentist);
    closeAt($c, '2026-11-20 15:00:00');

    $this->perio->openDraft($this->patient, $this->dentist); // borrador: no aparece

    expect($this->perio->timeline($this->patient))->toBe([
        ['snapshot_id' => $b->id, 'date' => '2026-11-02', 'change_count' => 2],
        ['snapshot_id' => $c->id, 'date' => '2026-11-20', 'change_count' => 0],
    ]);
});

test('comparación entre fechas: diferencia de índices y sitios con sondaje distinto', function () {
    [$a] = $this->perio->openDraft($this->patient, $this->dentist);
    $this->perio->updateSite($a, 16, 'MV', ['probing_depth_mm' => 6, 'bleeding_on_probing' => true]);
    $this->perio->updateSite($a, 21, 'V', ['probing_depth_mm' => 2]);
    $a = closeAt($a, '2026-10-01 15:00:00');

    [$b] = $this->perio->openDraft($this->patient, $this->dentist);
    $this->perio->updateSite($b, 16, 'MV', ['probing_depth_mm' => 4]);
    $this->perio->updateSite($b, 21, 'V', ['probing_depth_mm' => 2]);
    $this->perio->updateSite($b, 31, 'L', ['probing_depth_mm' => 3]);
    $b = closeAt($b, '2026-12-01 15:00:00');

    $cmp = $this->perio->compare($a, $b);

    expect($cmp['delta']['deep_pockets_count'])->toBe(-1)
        ->and($cmp['delta']['bop_pct'])->toBe(round(-100 / 192, 2))
        ->and($cmp['sites'])->toBe([
            ['tooth' => 16, 'site' => 'MV', 'before' => 6, 'after' => 4, 'diff' => -2],
            ['tooth' => 31, 'site' => 'L', 'before' => null, 'after' => 3, 'diff' => null],
        ]);
});

test('aislamiento: otra clínica no ve las sesiones', function () {
    [$draft] = $this->perio->openDraft($this->patient, $this->dentist);
    $other = Clinic::query()->create(['trade_name' => 'Otra clínica']);
    $foreign = User::factory()->create(['clinic_id' => $other->id])->assignRole(UserRole::Admin->value);

    $this->actingAs($foreign);

    expect(PeriodontogramSnapshot::query()->find($draft->id))->toBeNull();
    $this->get(route('patients.periodontogram', $this->patient))->assertNotFound();
});

test('permisos: recepción sin acceso, asistente solo lectura, odontólogo registra', function () {
    $this->get(route('patients.periodontogram', $this->patient))->assertOk()->assertSee('Periodontograma');

    $reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);
    $this->actingAs($reception)->get(route('patients.periodontogram', $this->patient))->assertForbidden();

    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);
    $this->actingAs($assistant)->get(route('patients.periodontogram', $this->patient))->assertOk();
    Volt::test('pages.periodontogram.index', ['patient' => $this->patient])
        ->assertDontSee('Abrir nueva sesión')
        ->call('openDraft')
        ->assertForbidden();
    expect(PeriodontogramSnapshot::query()->count())->toBe(0);
});

test('pantalla: abrir, registrar sondaje, alternar sangrado, rotar movilidad, cerrar y ver historial', function () {
    $component = Volt::test('pages.periodontogram.index', ['patient' => $this->patient])
        ->assertSee('Sin exploraciones periodontales todavía')
        ->call('openDraft')
        ->assertSee('Borrador en curso');

    $component->call('saveSite', 16, 'MV', 'probing_depth_mm', '6')
        ->call('saveSite', 16, 'MV', 'gingival_margin_mm', '2')
        ->call('toggleSite', 16, 'MV', 'bleeding_on_probing')
        ->call('cycleTooth', 16, 'mobility')
        ->call('cycleTooth', 16, 'mobility')
        ->call('cycleTooth', 16, 'furcation_buccal')
        ->call('saveGingiva', 16, '4')
        ->call('toggleTooth', 18, 'is_present')
        ->assertHasNoErrors();

    $draft = $this->perio->activeDraft($this->patient);
    $tooth = $draft->teeth()->where('tooth_number', 16)->first();
    $site = $draft->sites()->where('tooth_number', 16)->where('site_code', 'MV')->first();
    expect($site->probing_depth_mm)->toBe(6)->and($site->cal())->toBe(8)->and($site->bleeding_on_probing)->toBeTrue()
        ->and($tooth->mobility)->toBe(1)->and($tooth->furcation_buccal)->toBe(PerioFurcation::None)->and($tooth->keratinized_gingiva_mm)->toBe(4)
        ->and($draft->teeth()->where('tooth_number', 18)->value('is_present'))->toBeFalsy();

    // Valor fuera de rango: error visible, nada guardado.
    $component->call('saveSite', 16, 'V', 'probing_depth_mm', '20')->assertHasErrors('probing_depth_mm');
    expect($draft->sites()->where('site_code', 'V')->exists())->toBeFalse();

    $component->set('notes', 'Sangrado generalizado leve')
        ->call('closeSession')
        ->assertSee('Sesión cerrada')
        ->assertSee('Sangrado generalizado leve');

    expect(PeriodontogramSnapshot::query()->sole()->status)->toBe(PerioSnapshotStatus::Closed);

    // Una sesión cerrada no admite escrituras desde la pantalla.
    $component->call('saveSite', 16, 'MV', 'probing_depth_mm', '2')->assertStatus(404);
});

test('pantalla: comparar la sesión actual con una fecha anterior', function () {
    [$a] = $this->perio->openDraft($this->patient, $this->dentist);
    $this->perio->updateSite($a, 16, 'MV', ['probing_depth_mm' => 6]);
    $a = closeAt($a, '2026-10-01 15:00:00');
    [$b] = $this->perio->openDraft($this->patient, $this->dentist);
    $this->perio->updateSite($b, 16, 'MV', ['probing_depth_mm' => 4]);
    closeAt($b, '2026-12-01 15:00:00');

    Volt::test('pages.periodontogram.index', ['patient' => $this->patient])
        ->assertSee('01/12/2026')
        ->set('compareId', (string) $a->id)
        ->assertSee('Sitios con sondaje distinto: 1')
        ->assertSee('16 MV: 6 → 4 mm')
        ->call('viewSnapshot', $a->id)
        ->assertSee('Viendo sesión del 01/10/2026')
        ->assertSet('compareId', null);
});

test('la ficha del paciente enlaza al periodontograma solo con permiso', function () {
    $this->get(route('patients.show', $this->patient))->assertSee('ficha-periodontograma', false);

    $reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);
    $this->actingAs($reception)->get(route('patients.show', $this->patient))->assertDontSee('ficha-periodontograma', false);
});

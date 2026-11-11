<?php

use App\Enums\ClinicalNoteKind;
use App\Enums\Dentition;
use App\Enums\FindingCondition;
use App\Enums\TreatmentItemStatus;
use App\Enums\UserRole;
use App\Models\ClinicalNote;
use App\Models\OdontogramFinding;
use App\Models\Patient;
use App\Models\Service;
use App\Models\User;
use App\Services\OdontogramService;
use App\Services\PlanQuoteService;
use App\Services\TreatmentPlanService;
use Database\Seeders\CatalogoMinsaSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\ServiceCatalogSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CatalogoMinsaSeeder::class);
    $this->seed(ServiceCatalogSeeder::class);

    $this->dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);
    $this->actingAs($this->dentist);

    $this->patient = Patient::factory()->create(['birth_date' => '1990-01-01']);
    $this->plans = app(TreatmentPlanService::class);
    // El presupuesto del plan (enviar/aceptar) es PlanQuoteService; QuoteService es el presupuesto por hallazgos y no tiene send().
    $this->quotes = app(PlanQuoteService::class);
    $this->charts = app(OdontogramService::class);

    // Confirmar → enviar (recepción) → aceptar deja el plan activo para marcar ítems.
    $this->activatePlan = function ($plan): void {
        $quote = $this->plans->confirm($plan, $this->dentist);
        $this->actingAs($this->reception);
        $this->quotes->send($quote, $this->reception);
        $this->actingAs($this->dentist);
        $this->quotes->accept($quote->refresh(), $this->dentist);
    };
});

test('marcar ítem hecho resuelve la caries y registra restauración azul en nueva evolución', function () {
    $chart = $this->charts->openInitial($this->patient, Dentition::Adult);
    $caries = $this->charts->recordFinding($chart, [
        'finding_code' => 'lesion_caries',
        'tooth' => 16,
        'surfaces' => ['O'],
        'abbreviation' => 'CE',
    ]);

    $plan = $this->plans->create($this->patient, 'Operatoria 16', $this->dentist);
    $service = Service::query()->where('code', 'OPE-RC')->firstOrFail();
    $item = $this->plans->addItem($plan, $service, '1', '0.00', '16-O', $this->dentist);

    $quote = $this->plans->confirm($plan, $this->dentist);
    $this->actingAs($this->reception);
    $this->quotes->send($quote, $this->reception);
    $this->actingAs($this->dentist);
    $this->quotes->accept($quote->refresh(), $this->dentist);

    $this->plans->setItemStatus($item->fresh(), TreatmentItemStatus::Done, $this->dentist);

    expect($this->patient->activeOdontogram()?->version)->toBe(2);

    $caries->refresh();
    expect($caries->resolved_at)->not->toBeNull();

    $blue = OdontogramFinding::query()
        ->where('odontogram_id', $this->patient->activeOdontogram()?->id)
        ->where('finding_code', 'restauracion_definitiva')
        ->where('condition', FindingCondition::Good)
        ->where('tooth', 16)
        ->first();

    expect($blue)->not->toBeNull()
        ->and($blue->abbreviation)->toBe('R')
        ->and($blue->surfaces)->toBe(['O']);

    $note = ClinicalNote::query()
        ->where('patient_id', $this->patient->id)
        ->where('kind', ClinicalNoteKind::Evolution)
        ->latest('id')
        ->first();

    expect($note)->not->toBeNull()
        ->and($note->author_id)->toBe($this->dentist->id)
        ->and($note->body)->toContain('Procedimiento realizado:')
        ->and($note->body)->toContain('16-O');
});

test('un ítem sin pieza no resuelve hallazgos de otras piezas', function () {
    $chart = $this->charts->openInitial($this->patient, Dentition::Adult);
    $caries = $this->charts->recordFinding($chart, [
        'finding_code' => 'lesion_caries',
        'tooth' => 16,
        'surfaces' => ['O'],
        'abbreviation' => 'CD',
    ]);

    $plan = $this->plans->create($this->patient, 'Sin pieza', $this->dentist);
    $item = $this->plans->addItem($plan, Service::query()->where('code', 'OPE-RC')->firstOrFail(), '1', '0.00', null, $this->dentist);
    ($this->activatePlan)($plan);

    $this->plans->setItemStatus($item->fresh(), TreatmentItemStatus::Done, $this->dentist);

    expect($this->patient->activeOdontogram()?->version)->toBe(1)
        ->and($caries->fresh()->resolved_at)->toBeNull()
        ->and(ClinicalNote::query()->where('patient_id', $this->patient->id)->where('kind', ClinicalNoteKind::Evolution)->count())->toBe(1);
});

test('caries de esmalte con resina simple (regla del presupuesto) también se resuelve', function () {
    $chart = $this->charts->openInitial($this->patient, Dentition::Adult);
    $caries = $this->charts->recordFinding($chart, [
        'finding_code' => 'lesion_caries',
        'tooth' => 26,
        'surfaces' => ['M'],
        'abbreviation' => 'CE',
    ]);

    $plan = $this->plans->create($this->patient, 'Resina simple 26', $this->dentist);
    $item = $this->plans->addItem($plan, Service::query()->where('code', 'OPE-RS')->firstOrFail(), '1', '0.00', '26-M', $this->dentist);
    ($this->activatePlan)($plan);

    $this->plans->setItemStatus($item->fresh(), TreatmentItemStatus::Done, $this->dentist);

    $active = $this->patient->activeOdontogram();

    expect($active?->version)->toBe(2)
        ->and($caries->fresh()->resolved_at)->not->toBeNull();

    $blue = $active?->findings()->where('finding_code', 'restauracion_definitiva')->where('tooth', 26)->first();

    expect($blue)->not->toBeNull()
        ->and($blue->condition)->toBe(FindingCondition::Good)
        ->and($blue->surfaces)->toBe(['M'])
        ->and($blue->clinic_id)->toBe($active?->clinic_id)
        ->and($active?->findings()->where('finding_code', 'lesion_caries')->count())->toBe(0);
});

test('una exodoncia deja la pieza ausente sin arrastrar sus otros hallazgos a la evolución', function () {
    $chart = $this->charts->openInitial($this->patient, Dentition::Adult);
    $indicated = $this->charts->recordFinding($chart, [
        'finding_code' => 'extraccion_indicada',
        'tooth' => 36,
        'abbreviation' => 'EX',
    ]);
    $this->charts->recordFinding($chart, [
        'finding_code' => 'lesion_caries',
        'tooth' => 36,
        'surfaces' => ['O'],
        'abbreviation' => 'CD',
    ]);
    $this->charts->recordFinding($chart, [
        'finding_code' => 'lesion_caries',
        'tooth' => 16,
        'surfaces' => ['O'],
        'abbreviation' => 'CD',
    ]);

    $plan = $this->plans->create($this->patient, 'Exodoncia 36', $this->dentist);
    $item = $this->plans->addItem($plan, Service::query()->where('code', 'CIR-EXO')->firstOrFail(), '1', '0.00', '36', $this->dentist);
    ($this->activatePlan)($plan);

    $this->plans->setItemStatus($item->fresh(), TreatmentItemStatus::Done, $this->dentist);

    $active = $this->patient->activeOdontogram();

    expect($active?->version)->toBe(2)
        ->and($indicated->fresh()->resolved_at)->not->toBeNull()
        ->and($active?->findings()->where('tooth', 36)->pluck('finding_code')->all())->toBe(['pieza_ausente'])
        ->and($active?->findings()->where('tooth', 36)->value('abbreviation'))->toBe('DEX')
        ->and($active?->findings()->where('tooth', 16)->where('finding_code', 'lesion_caries')->count())->toBe(1)
        // La versión cerrada conserva el registro original (append-only).
        ->and($chart->findings()->where('tooth', 36)->count())->toBe(2);
});

test('volver a marcar hecho un ítem ya hecho no abre otra evolución', function () {
    $chart = $this->charts->openInitial($this->patient, Dentition::Adult);
    $this->charts->recordFinding($chart, [
        'finding_code' => 'lesion_caries',
        'tooth' => 16,
        'surfaces' => ['O'],
        'abbreviation' => 'CD',
    ]);

    $plan = $this->plans->create($this->patient, 'Doble clic', $this->dentist);
    $item = $this->plans->addItem($plan, Service::query()->where('code', 'OPE-RC')->firstOrFail(), '1', '0.00', '16-O', $this->dentist);
    ($this->activatePlan)($plan);

    $this->plans->setItemStatus($item->fresh(), TreatmentItemStatus::Done, $this->dentist);
    $this->plans->setItemStatus($item->fresh(), TreatmentItemStatus::Done, $this->dentist);

    expect($this->patient->activeOdontogram()?->version)->toBe(2)
        ->and(ClinicalNote::query()->where('patient_id', $this->patient->id)->where('kind', ClinicalNoteKind::Evolution)->count())->toBe(1);
});

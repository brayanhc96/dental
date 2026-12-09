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
    // Presupuesto de plan: se envía/acepta por PlanQuoteService (QuotePolicy exige plan_id null en QuoteService).
    $this->quotes = app(PlanQuoteService::class);
    $this->charts = app(OdontogramService::class);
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

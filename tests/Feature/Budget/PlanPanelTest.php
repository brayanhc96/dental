<?php

use App\Enums\QuoteStatus;
use App\Enums\TreatmentPlanStatus;
use App\Enums\UserRole;
use App\Models\Patient;
use App\Models\Quote;
use App\Models\Service;
use App\Models\TreatmentPlan;
use App\Models\User;
use App\Services\TreatmentPlanService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\ServiceCatalogSeeder;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(ServiceCatalogSeeder::class);

    $this->dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->patient = Patient::factory()->create();
});

test('la pestaña Plan y presupuesto muestra el plan y su presupuesto', function () {
    $this->actingAs($this->dentist);
    $plans = app(TreatmentPlanService::class);
    $plan = $plans->create($this->patient, 'Plan de prueba visible', $this->dentist);
    $plans->addItem($plan, Service::query()->where('code', 'OPE-RS')->firstOrFail(), '1', '0.00', '16', $this->dentist);
    $plans->confirm($plan, $this->dentist);

    $this->get(route('patients.show', [$this->patient, 'tab' => 'plan']))
        ->assertOk()
        ->assertSee('Plan y presupuesto')
        ->assertSee('Plan de prueba visible')
        ->assertSee('Presupuestos');
});

test('el panel confirma, envía y acepta desde la interfaz', function () {
    $this->actingAs($this->dentist);

    $component = Volt::test('patients.plan-panel', ['patientId' => $this->patient->id])
        ->set('newTitle', 'Rehabilitación')
        ->call('createPlan')
        ->assertHasNoErrors();

    $plan = TreatmentPlan::query()->where('title', 'Rehabilitación')->firstOrFail();

    $component->set('serviceId', Service::query()->where('code', 'OPE-RS')->value('id'))
        ->set('quantity', '2')
        ->set('discount', '0.00')
        ->call('addItem')
        ->assertHasNoErrors()
        ->call('confirmPlan')
        ->assertHasNoErrors();

    $quote = Quote::query()->where('plan_id', $plan->id)->firstOrFail();
    expect($quote->status)->toBe(QuoteStatus::Draft);

    $component->call('sendQuote', $quote->id)->assertHasNoErrors();
    expect($quote->refresh()->status)->toBe(QuoteStatus::Sent);

    $component->call('acceptQuote', $quote->id)->assertHasNoErrors();
    expect($plan->refresh()->status)->toBe(TreatmentPlanStatus::Active);
});

test('el panel muestra el error de negocio en lugar de romper la página', function () {
    $this->actingAs($this->dentist);

    Volt::test('patients.plan-panel', ['patientId' => $this->patient->id])
        ->set('newTitle', 'Sin ítems')
        ->call('createPlan')
        ->set('planId', TreatmentPlan::query()->where('title', 'Sin ítems')->value('id'))
        ->call('confirmPlan')
        ->assertHasErrors(['form']);
});

test('asistente ve el plan pero no puede crear ni enviar', function () {
    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);
    $this->actingAs($this->dentist);
    app(TreatmentPlanService::class)->create($this->patient, 'Solo lectura', $this->dentist);

    $this->actingAs($assistant);

    $this->get(route('patients.show', [$this->patient, 'tab' => 'plan']))
        ->assertOk()
        ->assertSee('Solo lectura')
        ->assertDontSee('Crear plan en borrador');
});

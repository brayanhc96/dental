<?php

use App\Enums\PaymentMethod;
use App\Enums\QuoteStatus;
use App\Enums\TreatmentItemStatus;
use App\Enums\TreatmentPlanStatus;
use App\Enums\UserRole;
use App\Exceptions\DomainRuleException;
use App\Models\AuditLog;
use App\Models\Clinic;
use App\Models\Patient;
use App\Models\Service;
use App\Models\TreatmentPlan;
use App\Models\TreatmentPlanItem;
use App\Models\User;
use App\Services\PatientBalance;
use App\Services\PaymentService;
use App\Services\PlanQuoteService;
use App\Services\TreatmentPlanService;
use App\Support\ClinicClock;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\ServiceCatalogSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(ServiceCatalogSeeder::class);

    $this->dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);
    $this->assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);
    $this->patient = Patient::factory()->create();
    $this->plans = app(TreatmentPlanService::class);
    $this->quotes = app(PlanQuoteService::class);
});

function serviceByCode(string $code): Service
{
    return Service::query()->where('code', $code)->firstOrFail();
}

function planWithItems(object $test): TreatmentPlan
{
    $plan = $test->plans->create($test->patient, 'Rehabilitación superior', $test->dentist);
    $test->plans->addItem($plan, serviceByCode('OPE-RC'), '2', '10.00', '16', $test->dentist);
    $test->plans->addItem($plan, serviceByCode('OPE-RS'), '1', '0.00', null, $test->dentist);

    return $plan->refresh();
}

test('flujo feliz: plan, confirmar, enviar, aceptar y plan activo', function () {
    $this->actingAs($this->dentist);
    $plan = planWithItems($this);

    // 2 × 160.00 − 10.00 + 1 × 120.00 = 430.00
    expect($plan->items()->count())->toBe(2);

    $quote = $this->plans->confirm($plan, $this->dentist);

    expect($plan->refresh()->status)->toBe(TreatmentPlanStatus::Pending)
        ->and($quote->status)->toBe(QuoteStatus::Draft)
        ->and((string) $quote->total)->toBe('430.00')
        ->and((string) $quote->discount_total)->toBe('10.00')
        ->and($quote->items()->count())->toBe(2);

    $this->actingAs($this->reception);
    $sent = $this->quotes->send($quote, $this->reception);

    expect($sent->status)->toBe(QuoteStatus::Sent)
        ->and($sent->sent_at)->not->toBeNull()
        ->and((int) round($sent->sent_at->diffInDays($sent->expires_at)))->toBe(PlanQuoteService::VALIDITY_DAYS);

    $this->actingAs($this->dentist);
    $accepted = $this->quotes->accept($sent, $this->dentist);

    expect($accepted->status)->toBe(QuoteStatus::Accepted)
        ->and($plan->refresh()->status)->toBe(TreatmentPlanStatus::Active)
        ->and(TreatmentPlanItem::query()->where('plan_id', $plan->id)->where('status', TreatmentItemStatus::Accepted->value)->count())->toBe(2);

    expect(AuditLog::query()->whereIn('action', ['quote.sent', 'quote.accepted', 'plan.activated', 'plan.confirmed'])->count())->toBe(4);
});

test('tras enviar el plan no se edita', function () {
    $this->actingAs($this->dentist);
    $plan = planWithItems($this);
    $quote = $this->plans->confirm($plan, $this->dentist);
    $this->quotes->send($quote, $this->dentist);

    expect(fn () => $this->plans->addItem($plan, serviceByCode('OPE-RS'), '1', '0.00', null, $this->dentist))
        ->toThrow(DomainRuleException::class, 'ya fue enviado');
});

test('rechazar devuelve el plan a borrador y reconfirmar crea otra versión', function () {
    $this->actingAs($this->dentist);
    $plan = planWithItems($this);
    $first = $this->plans->confirm($plan, $this->dentist);
    $this->quotes->send($first, $this->dentist);

    $rejected = $this->quotes->reject($first->refresh(), 'El paciente quiere esperar', $this->dentist);

    expect($rejected->status)->toBe(QuoteStatus::Rejected)
        ->and($rejected->decision_reason)->toBe('El paciente quiere esperar')
        ->and($plan->refresh()->status)->toBe(TreatmentPlanStatus::Draft);

    // Editable de nuevo.
    $this->plans->addItem($plan, serviceByCode('RX-PER'), '1', '0.00', null, $this->dentist);

    $second = $this->plans->confirm($plan->refresh(), $this->dentist);

    expect($second->version)->toBe(2)
        ->and($second->number)->toBe($first->number)
        ->and((string) $second->total)->toBe('445.00');
});

test('un presupuesto enviado caduca a los 30 días y no se acepta', function () {
    $this->actingAs($this->dentist);
    $plan = planWithItems($this);
    $quote = $this->plans->confirm($plan, $this->dentist);
    $sent = $this->quotes->send($quote, $this->dentist);

    $sent->update(['expires_at' => now()->subDay()]);

    $result = $this->quotes->accept($sent->refresh(), $this->dentist);

    expect($result->status)->toBe(QuoteStatus::Expired)
        ->and($plan->refresh()->status)->toBe(TreatmentPlanStatus::Draft);

    expect(AuditLog::query()->where('action', 'quote.expired')->exists())->toBeTrue();
});

test('cancelar un presupuesto exige motivo', function () {
    $this->actingAs($this->dentist);
    $plan = planWithItems($this);
    $quote = $this->plans->confirm($plan, $this->dentist);

    expect(fn () => $this->quotes->cancel($quote, '', $this->dentist))
        ->toThrow(DomainRuleException::class);

    $cancelled = $this->quotes->cancel($quote, 'Duplicado', $this->dentist);

    expect($cancelled->status)->toBe(QuoteStatus::Cancelled)
        ->and($plan->refresh()->status)->toBe(TreatmentPlanStatus::Draft);
});

test('cantidad × precio con descuento y redondeo a 2 decimales', function () {
    $this->actingAs($this->dentist);
    $plan = $this->plans->create($this->patient, 'Prueba de montos', $this->dentist);

    // 3 × 120.00 = 360.00; descuento 0.50 → 359.50 (cantidad entera, esquema de quote_items)
    $item = $this->plans->addItem($plan, serviceByCode('OPE-RS'), '3', '0.50', null, $this->dentist);

    expect((string) $item->unit_price)->toBe('120.00');
    expect($this->quotes->gross($item->refresh())->__toString())->toBe('360.00');

    $quote = $this->plans->confirm($plan, $this->dentist);

    expect((string) $quote->items()->first()->line_total)->toBe('359.50')
        ->and((string) $quote->total)->toBe('359.50');
});

test('el descuento no puede superar el importe del ítem', function () {
    $this->actingAs($this->dentist);
    $plan = $this->plans->create($this->patient, 'Descuento grande', $this->dentist);

    expect(fn () => $this->plans->addItem($plan, serviceByCode('OPE-RS'), '1', '500.00', null, $this->dentist))
        ->toThrow(DomainRuleException::class, 'descuento');
});

test('asistente no escribe planes y recepción no crea planes', function () {
    $this->actingAs($this->assistant);
    expect(fn () => $this->plans->create($this->patient, 'No debería', $this->assistant))
        ->toThrow(DomainRuleException::class);

    $this->actingAs($this->reception);
    expect(fn () => $this->plans->create($this->patient, 'Tampoco', $this->reception))
        ->toThrow(DomainRuleException::class);
});

test('un plan y su presupuesto de otra clínica no se ven', function () {
    $other = Clinic::query()->create(['trade_name' => 'Remota']);
    $foreignPatient = Patient::factory()->create(['clinic_id' => $other->id]);
    // clinic_id va en $guarded: se fija con forceFill (no con create) para dejar el plan en la otra clínica.
    $foreignPlan = (new TreatmentPlan)->forceFill([
        'clinic_id' => $other->id,
        'patient_id' => $foreignPatient->id,
        'title' => 'Ajeno',
        'status' => TreatmentPlanStatus::Draft,
    ]);
    $foreignPlan->save();

    $this->actingAs($this->dentist);

    expect(TreatmentPlan::query()->whereKey($foreignPlan->id)->exists())->toBeFalse()
        ->and(TreatmentPlan::query()->where('patient_id', $foreignPatient->id)->count())->toBe(0);
});

test('flujo plan → presupuesto → abono imputado al presupuesto', function () {
    $this->actingAs($this->dentist);
    $plan = planWithItems($this);
    $quote = $this->plans->confirm($plan, $this->dentist);
    $this->quotes->send($quote, $this->dentist);
    $this->quotes->accept($quote->refresh(), $this->dentist);

    $this->actingAs($this->reception);
    $payment = app(PaymentService::class)->register([
        'patient_id' => $this->patient->id,
        'amount' => '200.00',
        'method' => PaymentMethod::Yape,
        'reference' => 'OP-778899',
        'paid_date' => ClinicClock::today()->toDateString(),
    ], [['quote_id' => $quote->id, 'amount' => '200.00']]);

    $quote->refresh();

    expect((string) $quote->paid_total)->toBe('200.00')
        ->and((string) $quote->balanceDue())->toBe('230.00')
        ->and((string) app(PatientBalance::class)->owed($this->patient))->toBe('230.00')
        ->and($payment->allocations()->count())->toBe(1);
});

test('no se puede imputar un abono a un presupuesto no aceptado', function () {
    $this->actingAs($this->dentist);
    $plan = planWithItems($this);
    $quote = $this->plans->confirm($plan, $this->dentist);

    $this->actingAs($this->reception);

    expect(fn () => app(PaymentService::class)->register([
        'patient_id' => $this->patient->id,
        'amount' => '50.00',
        'method' => PaymentMethod::Yape,
        'reference' => 'OP-000111',
        'paid_date' => ClinicClock::today()->toDateString(),
    ], [['quote_id' => $quote->id, 'amount' => '50.00']]))->toThrow(DomainRuleException::class);
});

test('recepción envía presupuestos; asistente no puede enviar ni aceptar', function () {
    $this->actingAs($this->dentist);
    $plan = planWithItems($this);
    $quote = $this->plans->confirm($plan, $this->dentist);

    $this->actingAs($this->assistant);
    expect(fn () => $this->quotes->send($quote, $this->assistant))->toThrow(DomainRuleException::class);

    $this->actingAs($this->reception);
    expect($this->quotes->send($quote, $this->reception)->status)->toBe(QuoteStatus::Sent);
    expect(fn () => $this->quotes->cancel($quote->refresh(), 'Prueba', $this->reception))->toThrow(DomainRuleException::class);
});

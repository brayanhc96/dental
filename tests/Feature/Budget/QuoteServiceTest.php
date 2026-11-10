<?php

use App\Enums\Dentition;
use App\Enums\QuoteStatus;
use App\Enums\UserRole;
use App\Exceptions\DomainRuleException;
use App\Models\Patient;
use App\Models\Quote;
use App\Models\Service;
use App\Models\ServicePrice;
use App\Models\User;
use App\Services\BillableQuoteItem;
use App\Services\OdontogramService;
use App\Services\QuoteService;
use App\Support\Money;
use Database\Seeders\CatalogoMinsaSeeder;
use Database\Seeders\Permissions\BudgetPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\ServiceCatalogSeeder;
use Illuminate\Auth\Access\AuthorizationException;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BudgetPermissionsSeeder::class);
    $this->seed(CatalogoMinsaSeeder::class);
    $this->seed(ServiceCatalogSeeder::class);
});

function budgetDentist(): User
{
    return User::factory()->create()->assignRole(UserRole::Dentist->value);
}

function budgetPatientWithCaries(User $dentist, string $abbreviation = 'CE', int $tooth = 16): Patient
{
    test()->actingAs($dentist);
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);
    $chart = app(OdontogramService::class)->openInitial($patient, Dentition::Adult);
    app(OdontogramService::class)->recordFinding($chart, [
        'finding_code' => 'lesion_caries',
        'tooth' => $tooth,
        'surfaces' => ['O'],
        'abbreviation' => $abbreviation,
    ]);

    return $patient;
}

test('caries CE arma línea con el precio del PriceResolver', function () {
    $patient = budgetPatientWithCaries(budgetDentist());

    $quote = app(QuoteService::class)->openDraft($patient);

    expect($quote->status)->toBe(QuoteStatus::Draft)
        ->and($quote->number)->toStartWith('PR-')
        ->and((string) $quote->paid_total)->toBe('0.00')
        ->and($quote->items)->toHaveCount(1)
        ->and($quote->items->first()->service->code)->toBe('OPE-RS')
        ->and((string) $quote->items->first()->unit_price)->toBe('120.00')
        ->and((string) $quote->total)->toBe('120.00');
});

test('sin regla el hallazgo no genera línea y el ítem manual usa el catálogo', function () {
    $dentist = budgetDentist();
    test()->actingAs($dentist);
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);
    $chart = app(OdontogramService::class)->openInitial($patient, Dentition::Adult);
    $finding = app(OdontogramService::class)->recordFinding($chart, [
        'finding_code' => 'macrodoncia',
        'tooth' => 11,
        'abbreviation' => 'MAC',
    ]);

    $quotes = app(QuoteService::class);
    $quote = $quotes->openDraft($patient);

    expect($quote->items)->toHaveCount(0);

    $service = Service::query()->where('code', 'RX-PER')->firstOrFail();
    $quotes->addManualItem($quote, $service, 1, null, $finding->id);
    $quote->refresh();

    expect($quote->items)->toHaveCount(1)
        ->and((string) $quote->total)->toBe('15.00')
        ->and($quote->items->first()->odontogram_finding_id)->toBe($finding->id);
});

test('extracción indicada usa la regla y el precio vigente, no un monto fijo', function () {
    $dentist = budgetDentist();
    test()->actingAs($dentist);
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);
    $chart = app(OdontogramService::class)->openInitial($patient, Dentition::Adult);
    app(OdontogramService::class)->recordFinding($chart, [
        'finding_code' => 'extraccion_indicada',
        'tooth' => 18,
        'abbreviation' => 'EX',
    ]);

    $service = Service::query()->where('code', 'CIR-EXO')->firstOrFail();
    ServicePrice::query()->where('service_id', $service->id)->update(['price' => '80.00']);

    $quote = app(QuoteService::class)->openDraft($patient);

    expect($quote->items)->toHaveCount(1)
        ->and((string) $quote->items->first()->unit_price)->toBe('80.00');
});

test('el descuento se prorratea y el total cierra', function () {
    $dentist = budgetDentist();
    $patient = budgetPatientWithCaries($dentist, 'CE', 16);
    $chart = $patient->activeOdontogram();
    app(OdontogramService::class)->recordFinding($chart, [
        'finding_code' => 'lesion_caries',
        'tooth' => 26,
        'surfaces' => ['O'],
        'abbreviation' => 'CD',
    ]);

    $quotes = app(QuoteService::class);
    $quote = $quotes->syncFindings($quotes->openDraft($patient));
    $quote = $quotes->setDiscount($quote, Money::of('0.01'));

    $shares = $quote->items->map(fn ($item) => (string) $item->discount_amount)->sort()->values()->all();

    expect($shares)->toBe(['0.00', '0.01'])
        ->and((string) $quote->discount_total)->toBe('0.01')
        ->and((string) $quote->total)->toBe('279.99');
});

test('aprobar deja accepted y billableItems devuelve el saldo', function () {
    $patient = budgetPatientWithCaries(budgetDentist());
    $quotes = app(QuoteService::class);
    $quote = $quotes->accept($quotes->openDraft($patient));

    expect($quote->status)->toBe(QuoteStatus::Accepted)
        ->and($quote->status->value)->toBe('accepted')
        ->and($quote->accepted_at)->not->toBeNull();

    $quote->forceFill(['paid_total' => '50.00'])->save();

    $billable = $quotes->billableItems($patient->fresh());

    expect($billable)->toHaveCount(1)
        ->and($billable->first())->toBeInstanceOf(BillableQuoteItem::class)
        ->and((string) $billable->first()->balance)->toBe('70.00')
        ->and($billable->first()->quote->id)->toBe($quote->id);

    $quotes->openDraft($patient);
    $second = Quote::query()->where('patient_id', $patient->id)->where('status', QuoteStatus::Draft)->first();
    expect($quotes->billableItems($patient->fresh()))->toHaveCount(1)
        ->and($second)->not->toBeNull();
});

test('rechazar no queda cobrable', function () {
    $patient = budgetPatientWithCaries(budgetDentist());
    $quotes = app(QuoteService::class);
    $quote = $quotes->reject($quotes->openDraft($patient));

    expect($quote->status)->toBe(QuoteStatus::Rejected)
        ->and($quote->status->value)->toBe('rejected')
        ->and($quote->accepted_at)->toBeNull()
        ->and($quotes->billableItems($patient))->toHaveCount(0);
});

test('el asistente no administra presupuestos', function () {
    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);

    expect($assistant->can('quotes.manage'))->toBeFalse()
        ->and($assistant->can('quotes.accept'))->toBeFalse();
});

test('nueva versión copia ítems y deja el enviado cancelado', function () {
    $patient = budgetPatientWithCaries(budgetDentist());
    $quotes = app(QuoteService::class);
    $sent = $quotes->send($quotes->openDraft($patient));
    $draft = $quotes->createVersion($sent);

    expect($draft->status)->toBe(QuoteStatus::Draft)
        ->and($draft->version)->toBe(2)
        ->and($draft->parent_quote_id)->toBe($sent->id)
        ->and($draft->number)->toBe($sent->number)
        ->and($draft->items)->toHaveCount(1)
        ->and($sent->fresh()->status)->toBe(QuoteStatus::Cancelled);
});

test('firma en consultorio guarda hash y accepted_via', function () {
    $patient = budgetPatientWithCaries(budgetDentist());
    $quotes = app(QuoteService::class);
    $quote = $quotes->acceptInClinic($quotes->openDraft($patient), 'Ana Pérez');

    expect($quote->status)->toBe(QuoteStatus::Accepted)
        ->and($quote->accepted_via)->toBe('in_clinic')
        ->and($quote->signatures)->toHaveCount(1)
        ->and($quote->signatures->first()->signer_name)->toBe('Ana Pérez')
        ->and($quote->signatures->first()->document_hash)->toBe($quote->documentHash())
        ->and($quote->signatures->first()->clinic_id)->toBe($quote->clinic_id);
});

test('un presupuesto aprobado no se versiona', function () {
    $patient = budgetPatientWithCaries(budgetDentist());
    $quotes = app(QuoteService::class);
    $accepted = $quotes->accept($quotes->openDraft($patient));

    expect($accepted->accepted_via)->toBe('staff')
        ->and(fn () => $quotes->createVersion($accepted))->toThrow(AuthorizationException::class)
        ->and(Quote::query()->where('number', $accepted->number)->count())->toBe(1);
});

test('solo se versiona la última versión del número', function () {
    $patient = budgetPatientWithCaries(budgetDentist());
    $quotes = app(QuoteService::class);
    $v1 = $quotes->reject($quotes->send($quotes->openDraft($patient)));
    $v2 = $quotes->send($quotes->createVersion($v1));

    expect($v2->version)->toBe(2)
        ->and(fn () => $quotes->createVersion($v1->fresh()))->toThrow(DomainRuleException::class)
        ->and(Quote::query()->where('number', $v1->number)->count())->toBe(2);
});

test('un enviado caducado no se acepta ni se firma', function () {
    $patient = budgetPatientWithCaries(budgetDentist());
    $quotes = app(QuoteService::class);
    $sent = $quotes->send($quotes->openDraft($patient));
    $sent->forceFill(['expires_at' => now()->subDay()])->save();

    expect(fn () => $quotes->acceptInClinic($sent->fresh(), 'Ana Pérez'))->toThrow(DomainRuleException::class)
        ->and(fn () => $quotes->accept($sent->fresh()))->toThrow(DomainRuleException::class)
        ->and($sent->fresh()->status)->toBe(QuoteStatus::Sent)
        ->and($sent->fresh()->signatures()->count())->toBe(0);
});

test('un presupuesto de plan no se acepta ni versiona desde esta pantalla', function () {
    $dentist = budgetDentist();
    $planQuote = (new Quote)->forceFill(['plan_id' => 1, 'status' => QuoteStatus::Sent]);

    expect($dentist->can('accept', $planQuote))->toBeFalse()
        ->and($dentist->can('send', $planQuote->forceFill(['status' => QuoteStatus::Draft])))->toBeFalse()
        ->and($dentist->can('version', $planQuote->forceFill(['status' => QuoteStatus::Sent])))->toBeFalse();
});

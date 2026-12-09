<?php

use App\Enums\InventoryCategory;
use App\Enums\StockMovementReason;
use App\Enums\TreatmentItemStatus;
use App\Enums\UserRole;
use App\Models\Patient;
use App\Models\Service;
use App\Models\StockMovement;
use App\Models\TreatmentConsumable;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\PlanQuoteService;
use App\Services\TreatmentConsumableService;
use App\Services\TreatmentPlanService;
use Database\Seeders\Permissions\InventoryPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\ServiceCatalogSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(InventoryPermissionsSeeder::class);
    $this->seed(ServiceCatalogSeeder::class);

    $this->admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);
    $this->actingAs($this->admin);

    $this->links = app(TreatmentConsumableService::class);
    $this->service = Service::query()->where('code', 'OPE-RC')->firstOrFail();
    $this->anesthesia = app(InventoryService::class)->create([
        'name' => 'Anestesia', 'category' => InventoryCategory::Consumables->value, 'unit' => 'cartuchos',
        'stock_quantity' => '10', 'min_quantity' => '2',
    ]);
    $this->resin = app(InventoryService::class)->create([
        'name' => 'Resina', 'category' => InventoryCategory::Consumables->value, 'unit' => 'jeringas',
        'stock_quantity' => '1', 'min_quantity' => '0',
    ]);
});

/** Plan con un ítem del servicio, presupuesto aceptado: listo para marcar como hecho. */
function acceptedPlanItem(object $t, string $quantity = '1')
{
    $t->actingAs($t->dentist);
    $plans = app(TreatmentPlanService::class);
    $quotes = app(PlanQuoteService::class);
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);

    $plan = $plans->create($patient, 'Operatoria', $t->dentist);
    $item = $plans->addItem($plan, $t->service, $quantity, '0.00', '16-O', $t->dentist);
    $quote = $plans->confirm($plan, $t->dentist);
    $t->actingAs($t->reception);
    $quotes->send($quote, $t->reception);
    $t->actingAs($t->dentist);
    $quotes->accept($quote->refresh(), $t->dentist);

    return $item->fresh();
}

test('vincula un tratamiento con un artículo y rechaza el duplicado', function () {
    $link = $this->links->create($this->service->id, $this->anesthesia->id, '2', 'por sesión');

    expect((string) $link->quantity)->toBe('2.00')
        ->and($link->note)->toBe('por sesión')
        ->and($link->clinic_id)->toBe($this->admin->clinic_id);

    expect(fn () => $this->links->create($this->service->id, $this->anesthesia->id, '1'))
        ->toThrow(ValidationException::class, 'Este tratamiento ya consume este artículo.');
});

test('valida cantidad mayor que cero y hasta 9999', function (string $quantity) {
    expect(fn () => $this->links->create($this->service->id, $this->anesthesia->id, $quantity))
        ->toThrow(ValidationException::class);
})->with(['0', '-1', '10000', 'abc', '1.234']);

test('editar cantidad y nota; nota vacía la borra', function () {
    $link = $this->links->create($this->service->id, $this->anesthesia->id, '2', 'por sesión');

    $this->links->update($link, '3.5', '');

    expect((string) $link->fresh()->quantity)->toBe('3.50')
        ->and($link->fresh()->note)->toBeNull();
});

test('marcar el ítem del plan como hecho descuenta los insumos vinculados', function () {
    $this->links->create($this->service->id, $this->anesthesia->id, '2');
    $item = acceptedPlanItem($this);

    app(TreatmentPlanService::class)->setItemStatus($item, TreatmentItemStatus::Done, $this->dentist);

    expect((string) $this->anesthesia->fresh()->stock_quantity)->toBe('8.00');

    $movement = StockMovement::query()->where('reason', StockMovementReason::Consumption->value)->sole();
    expect((string) $movement->delta)->toBe('-2.00')
        ->and($movement->reference_type)->toBe(StockMovement::REFERENCE_TREATMENT)
        ->and($movement->reference_id)->toBe($item->id)
        ->and($movement->created_by)->toBe($this->dentist->id);
});

test('la cantidad del ítem del plan multiplica el consumo', function () {
    $this->links->create($this->service->id, $this->anesthesia->id, '2');
    $item = acceptedPlanItem($this, '3');

    app(TreatmentPlanService::class)->setItemStatus($item, TreatmentItemStatus::Done, $this->dentist);

    expect((string) $this->anesthesia->fresh()->stock_quantity)->toBe('4.00');
});

test('marcar como hecho dos veces no descuenta dos veces', function () {
    $this->links->create($this->service->id, $this->anesthesia->id, '2');
    $item = acceptedPlanItem($this);
    $plans = app(TreatmentPlanService::class);

    $plans->setItemStatus($item, TreatmentItemStatus::Done, $this->dentist);
    $plans->setItemStatus($item->fresh(), TreatmentItemStatus::Accepted, $this->dentist);
    $plans->setItemStatus($item->fresh(), TreatmentItemStatus::Done, $this->dentist);

    expect((string) $this->anesthesia->fresh()->stock_quantity)->toBe('8.00')
        ->and(StockMovement::query()->where('reason', 'consumption')->count())->toBe(1);
});

test('sin stock suficiente se descuenta hasta cero y el tratamiento igual queda hecho', function () {
    $this->links->create($this->service->id, $this->resin->id, '3');
    $item = acceptedPlanItem($this);

    app(TreatmentPlanService::class)->setItemStatus($item, TreatmentItemStatus::Done, $this->dentist);

    expect($item->fresh()->status)->toBe(TreatmentItemStatus::Done)
        ->and((string) $this->resin->fresh()->stock_quantity)->toBe('0.00')
        ->and((string) StockMovement::query()->where('reason', 'consumption')->sole()->delta)->toBe('-1.00');
});

test('un tratamiento sin insumos vinculados no toca el inventario', function () {
    $item = acceptedPlanItem($this);

    app(TreatmentPlanService::class)->setItemStatus($item, TreatmentItemStatus::Done, $this->dentist);

    expect(StockMovement::query()->where('reason', 'consumption')->count())->toBe(0);
});

test('pantalla: el administrador vincula, edita y desvincula', function () {
    $component = Volt::test('pages.inventory.consumables')
        ->call('openCreate')
        ->set('form', ['service_id' => (string) $this->service->id, 'inventory_item_id' => (string) $this->anesthesia->id, 'quantity' => '2', 'note' => 'por sesión'])
        ->call('create')
        ->assertHasNoErrors()
        ->assertSee($this->service->name)
        ->assertSee('Anestesia');

    $link = TreatmentConsumable::query()->sole();

    $component->call('startEdit', $link->id)
        ->set('edit', ['quantity' => '0', 'note' => ''])
        ->call('saveEdit')
        ->assertHasErrors(['edit.quantity'])
        ->set('edit', ['quantity' => '4', 'note' => ''])
        ->call('saveEdit')
        ->assertHasNoErrors()
        ->call('confirmDelete', $link->id)
        ->call('delete');

    expect(TreatmentConsumable::query()->count())->toBe(0);
});

test('el odontólogo solo ve los vínculos; recepción no entra', function () {
    $this->links->create($this->service->id, $this->anesthesia->id, '2');

    $this->actingAs($this->dentist);
    $this->get(route('inventory.consumables'))->assertOk()->assertSee('Anestesia')->assertDontSee('Vincular consumible');
    Volt::test('pages.inventory.consumables')->call('openCreate')->assertForbidden();

    $this->actingAs($this->reception);
    $this->get(route('inventory.consumables'))->assertForbidden();
});

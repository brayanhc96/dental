<?php

use App\Enums\InventoryMovementType;
use App\Enums\TreatmentItemStatus;
use App\Enums\UserRole;
use App\Exceptions\DomainRuleException;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\Patient;
use App\Models\Service;
use App\Models\ServiceConsumable;
use App\Models\Supplier;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\PlanQuoteService;
use App\Services\TreatmentPlanService;
use Database\Seeders\CatalogoMinsaSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\ServiceCatalogSeeder;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CatalogoMinsaSeeder::class); // el ítem hecho sincroniza el odontograma
    $this->seed(ServiceCatalogSeeder::class);

    $this->admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);
    $this->dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);
    $this->actingAs($this->assistant);

    $this->inventory = app(InventoryService::class);

    $this->makeItem = fn (array $attrs = []) => InventoryItem::query()->create($attrs + [
        'name' => 'Guantes '.fake()->unique()->numerify('###'),
        'unit' => 'unidad',
        'stock' => 0,
        'min_stock' => 0,
        'cost' => '0.00',
        'is_active' => true,
    ]);
});

test('entrada, salida y ajuste actualizan el stock y dejan kardex con usuario y motivo', function () {
    $item = ($this->makeItem)();

    $this->inventory->receive($item, '20', $this->assistant, '1.50', 'Compra F001-1');
    $this->inventory->issue($item, '5.5', $this->assistant, 'Vencido');
    $move = $this->inventory->adjust($item, '10', $this->assistant, 'Conteo físico');

    $item->refresh();

    expect((string) $item->stock)->toBe('10.000')
        ->and((string) $item->cost)->toBe('1.50')
        ->and((string) $move->quantity)->toBe('-4.500')
        ->and($move->type)->toBe(InventoryMovementType::Adjustment)
        ->and($move->user_id)->toBe($this->assistant->id)
        ->and($move->reason)->toBe('Conteo físico');

    $rows = InventoryMovement::query()->where('inventory_item_id', $item->id)->orderBy('id')->get();

    expect($rows)->toHaveCount(3)
        ->and($rows->pluck('type')->map->value->all())->toBe(['in', 'out', 'adjustment'])
        ->and($rows->map(fn ($r) => (string) $r->stock_after)->all())->toBe(['20.000', '14.500', '10.000']);
});

test('no se puede sacar más de lo que hay ni mover sin motivo', function () {
    $item = ($this->makeItem)(['stock' => 2]);

    expect(fn () => $this->inventory->issue($item, '3', $this->assistant, 'Uso'))->toThrow(DomainRuleException::class)
        ->and(fn () => $this->inventory->issue($item, '1', $this->assistant, ''))->toThrow(DomainRuleException::class)
        ->and(fn () => $this->inventory->receive($item, '0', $this->assistant))->toThrow(DomainRuleException::class)
        ->and(fn () => $this->inventory->receive($item, 'abc', $this->assistant))->toThrow(DomainRuleException::class);

    expect((string) $item->fresh()->stock)->toBe('2.000')
        ->and(InventoryMovement::query()->count())->toBe(0);
});

test('solo quien tiene inventory.manage puede mover el inventario', function () {
    $item = ($this->makeItem)(['stock' => 5]);

    expect(fn () => $this->inventory->receive($item, '1', $this->dentist))->toThrow(DomainRuleException::class);
});

test('alerta de stock bajo: activo, con mínimo y stock igual o menor', function () {
    $low = ($this->makeItem)(['stock' => 3, 'min_stock' => 5]);
    $equal = ($this->makeItem)(['stock' => 5, 'min_stock' => 5]);
    ($this->makeItem)(['stock' => 9, 'min_stock' => 5]);
    ($this->makeItem)(['stock' => 0, 'min_stock' => 0]); // sin mínimo: no alerta
    ($this->makeItem)(['stock' => 1, 'min_stock' => 5, 'is_active' => false]);

    expect(InventoryItem::query()->lowStock()->pluck('id')->sort()->values()->all())->toBe([$low->id, $equal->id])
        ->and($low->isLow())->toBeTrue();
});

describe('descuento al registrar tratamiento realizado', function () {
    beforeEach(function () {
        $this->actingAs($this->dentist);
        $this->patient = Patient::factory()->create(['birth_date' => '1990-01-01']);
        $this->plans = app(TreatmentPlanService::class);
        $this->quotes = app(PlanQuoteService::class);

        $this->service = Service::query()->where('code', 'OPE-RC')->firstOrFail();
        $this->resin = ($this->makeItem)(['name' => 'Resina A2', 'unit' => 'g', 'stock' => 20]);
        $this->glove = ($this->makeItem)(['name' => 'Guantes', 'stock' => 100]);
        ServiceConsumable::query()->create(['service_id' => $this->service->id, 'inventory_item_id' => $this->resin->id, 'quantity' => '1.5']);
        ServiceConsumable::query()->create(['service_id' => $this->service->id, 'inventory_item_id' => $this->glove->id, 'quantity' => '2']);

        // Plan activo con un ítem de 2 unidades del servicio.
        $plan = $this->plans->create($this->patient, 'Operatoria', $this->dentist);
        $this->planItem = $this->plans->addItem($plan, $this->service, '2', '0.00', '16-O', $this->dentist);
        $quote = $this->plans->confirm($plan, $this->dentist);
        $this->actingAs($this->reception);
        $this->quotes->send($quote, $this->reception);
        $this->actingAs($this->dentist);
        $this->quotes->accept($quote->refresh(), $this->dentist);
    });

    test('marcar hecho descuenta cantidad × unidades y es idempotente', function () {
        $this->plans->setItemStatus($this->planItem->fresh(), TreatmentItemStatus::Done, $this->dentist);

        expect((string) $this->resin->fresh()->stock)->toBe('17.000')
            ->and((string) $this->glove->fresh()->stock)->toBe('96.000');

        $move = InventoryMovement::query()->where('inventory_item_id', $this->resin->id)->first();
        expect($move->type)->toBe(InventoryMovementType::Out)
            ->and($move->treatment_plan_item_id)->toBe($this->planItem->id)
            ->and($move->user_id)->toBe($this->dentist->id);

        // Segunda llamada directa: no vuelve a descontar.
        $this->inventory->consumeForPlanItem($this->planItem->fresh(), $this->dentist);

        expect((string) $this->resin->fresh()->stock)->toBe('17.000')
            ->and(InventoryMovement::query()->where('treatment_plan_item_id', $this->planItem->id)->count())->toBe(2);
    });

    test('reabrir el ítem devuelve el stock', function () {
        $this->plans->setItemStatus($this->planItem->fresh(), TreatmentItemStatus::Done, $this->dentist);
        $this->plans->setItemStatus($this->planItem->fresh(), TreatmentItemStatus::Accepted, $this->dentist);

        expect((string) $this->resin->fresh()->stock)->toBe('20.000')
            ->and((string) $this->glove->fresh()->stock)->toBe('100.000');

        // Y al volver a hacerlo, descuenta de nuevo una sola vez.
        $this->plans->setItemStatus($this->planItem->fresh(), TreatmentItemStatus::Done, $this->dentist);

        expect((string) $this->resin->fresh()->stock)->toBe('17.000');
    });

    test('si falta stock descuenta lo disponible y no bloquea el tratamiento', function () {
        $this->resin->update(['stock' => 1]);

        $this->plans->setItemStatus($this->planItem->fresh(), TreatmentItemStatus::Done, $this->dentist);

        expect((string) $this->resin->fresh()->stock)->toBe('0.000')
            ->and($this->planItem->fresh()->status)->toBe(TreatmentItemStatus::Done);
    });
});

test('sugerencia de reposición usa el consumo de 90 días', function () {
    $item = ($this->makeItem)(['name' => 'Anestesia', 'min_stock' => 5]);
    $quiet = ($this->makeItem)(['name' => 'Algodón', 'stock' => 50, 'min_stock' => 5]);

    $this->inventory->receive($item, '100', $this->assistant);
    $this->inventory->issue($item, '90', $this->assistant, 'Consumo del trimestre');

    // 90 usados en 90 días = 1/día → 30 días de cobertura + mínimo 5 = 35; hay 10 → sugiere 25.
    $rows = $this->inventory->reorderSuggestions();

    expect($rows)->toHaveCount(1)
        ->and($rows->first()['item']->id)->toBe($item->id)
        ->and($rows->first()['suggested'])->toBe('25')
        ->and($rows->first()['days_cover'])->toBe('10')
        ->and($rows->pluck('item.id')->all())->not->toContain($quiet->id);
});

test('los movimientos fuera de la ventana de 90 días no cuentan', function () {
    $item = ($this->makeItem)(['name' => 'Seda', 'stock' => 10, 'min_stock' => 2]);

    $this->inventory->receive($item, '50', $this->assistant);
    $this->inventory->issue($item, '50', $this->assistant, 'Antiguo');
    InventoryMovement::query()->update(['created_at' => now()->subDays(120)]);

    // Sin consumo reciente: objetivo = mínimo (2); stock 10 → nada que reponer.
    expect($this->inventory->reorderSuggestions())->toBeEmpty();
});

test('página Inventario: ver exige inventory.view y crear exige inventory.manage', function () {
    $this->actingAs($this->reception)->get(route('inventory.index'))->assertForbidden();
    $this->actingAs($this->dentist)->get(route('inventory.index'))->assertOk()->assertSee('Inventario');
    $this->actingAs($this->assistant)->get(route('inventory.index'))->assertOk();

    // El odontólogo ve pero no puede crear.
    $this->actingAs($this->dentist);
    Volt::test('pages.inventory.index')
        ->set('name', 'Mascarillas')
        ->call('saveItem')
        ->assertForbidden();

    expect(InventoryItem::query()->where('name', 'Mascarillas')->exists())->toBeFalse();
});

test('la asistente crea proveedor e insumo con stock inicial y asigna consumo a un servicio', function () {
    $this->actingAs($this->assistant);

    Volt::test('pages.inventory.index')
        ->set('sName', 'Dental Perú SAC')
        ->set('sRuc', '20123456789')
        ->call('saveSupplier')
        ->assertHasNoErrors();

    $supplier = Supplier::query()->where('name', 'Dental Perú SAC')->firstOrFail();

    Volt::test('pages.inventory.index')
        ->set('name', 'Anestesia lidocaína')
        ->set('unit', 'carpule')
        ->set('min_stock', '10')
        ->set('cost', '2.50')
        ->set('supplier_id', (string) $supplier->id)
        ->set('initial_stock', '40')
        ->call('saveItem')
        ->assertHasNoErrors();

    $item = InventoryItem::query()->where('name', 'Anestesia lidocaína')->firstOrFail();

    expect((string) $item->stock)->toBe('40.000')
        ->and($item->supplier_id)->toBe($supplier->id)
        ->and((string) $item->cost)->toBe('2.50')
        ->and(InventoryMovement::query()->where('inventory_item_id', $item->id)->value('reason'))->toBe('Stock inicial');

    $service = Service::query()->where('code', 'OPE-RC')->firstOrFail();

    Volt::test('pages.inventory.index')
        ->set('cServiceId', (string) $service->id)
        ->set('cItemId', (string) $item->id)
        ->set('cQty', '1')
        ->call('saveConsumable')
        ->assertHasNoErrors();

    expect(ServiceConsumable::query()->where('service_id', $service->id)->where('inventory_item_id', $item->id)->exists())->toBeTrue();

    // Movimiento manual desde la página.
    Volt::test('pages.inventory.index')
        ->call('startMove', $item->id, 'out')
        ->set('moveQty', '4')
        ->set('moveReason', 'Uso en limpieza')
        ->call('saveMove')
        ->assertHasNoErrors();

    expect((string) $item->fresh()->stock)->toBe('36.000');
});

test('el kardex muestra los movimientos del insumo', function () {
    $item = ($this->makeItem)(['name' => 'Hilo dental']);
    $this->inventory->receive($item, '12', $this->assistant, null, 'Compra enero');

    $this->actingAs($this->dentist)
        ->get(route('inventory.kardex', $item->id))
        ->assertOk()
        ->assertSee('Hilo dental')
        ->assertSee('Compra enero');

    $this->actingAs($this->reception)->get(route('inventory.kardex', $item->id))->assertForbidden();
});

<?php

use App\Enums\PurchaseOrderStatus;
use App\Enums\UserRole;
use App\Models\Clinic;
use App\Models\InventoryItem;
use App\Models\PurchaseOrder;
use App\Models\StockMovement;
use App\Models\SupplierItem;
use App\Models\User;
use App\Services\InventoryReorderService;
use App\Services\InventoryService;
use App\Services\PurchaseOrderService;
use App\Services\SupplierItemService;
use App\Services\SupplierService;
use Database\Seeders\Permissions\InventoryPermissionsSeeder;
use Database\Seeders\Permissions\PurchaseOrdersPermissionsSeeder;
use Database\Seeders\Permissions\SuppliersPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(InventoryPermissionsSeeder::class);
    $this->seed(SuppliersPermissionsSeeder::class);
    $this->seed(PurchaseOrdersPermissionsSeeder::class);

    $this->admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->actingAs($this->admin);
    $this->reorder = app(InventoryReorderService::class);
});

function roSupplier(string $name, ?string $leadTime = '0', bool $preferred = false): int
{
    return app(SupplierService::class)->create([
        'name' => $name, 'phone' => '', 'email' => '', 'address' => '', 'notes' => '',
        'website' => '', 'payment_terms' => '', 'lead_time_days' => $leadTime ?? '', 'is_preferred' => $preferred,
    ])->id;
}

function roItem(string $name, string $stock, string $min = '0'): InventoryItem
{
    return app(InventoryService::class)->create([
        'name' => $name, 'category' => 'consumables', 'unit' => 'cajas',
        'stock_quantity' => $stock, 'min_quantity' => $min,
    ]);
}

function roLink(int $supplierId, InventoryItem $item, ?string $price = null): void
{
    app(SupplierItemService::class)->create(['supplier_id' => $supplierId, 'inventory_item_id' => $item->id, 'price' => $price ?? '']);
}

/** Registra una salida y la fecha hace `daysAgo` días. */
function roConsume(InventoryItem $item, string $qty, int $daysAgo = 1): void
{
    app(InventoryService::class)->adjust($item->fresh(), '-'.$qty, 'consumption');
    StockMovement::query()->where('inventory_item_id', $item->id)->latest('id')->first()
        ->forceFill(['created_at' => now()->subDays($daysAgo)])->save();
}

test('la fórmula de la referencia: punto, cobertura de 30 días y cantidad sugerida', function () {
    // Stock 100, consume 90 en 90 días → diario 1.00; plazo 15 → punto máx(5, 15) = 15.
    $item = roItem('Guantes de nitrilo', '100', '5');
    $supplier = roSupplier('Distribuidora Dental Lima', '15');
    roLink($supplier, $item, '12.50');
    roConsume($item, '90', 10);

    [$s] = $this->reorder->suggestions();

    expect($s['inventory_item_id'])->toBe($item->id)
        ->and($s['usage_90d'])->toBe('90.00')
        ->and($s['daily_usage'])->toBe('1.00')
        ->and($s['lead_time_days'])->toBe(15)
        ->and($s['stock_quantity'])->toBe('10.00')
        ->and($s['on_order'])->toBe('0.00')
        ->and($s['reorder_point'])->toBe('15.00')
        // 15 + techo(1.00 × 30) − 10 = 35
        ->and($s['suggested_quantity'])->toBe('35.00')
        ->and($s['supplier_id'])->toBe($supplier)
        ->and($s['supplier_name'])->toBe('Distribuidora Dental Lima')
        ->and($s['unit_price'])->toBe('12.50');
});

test('el mínimo del artículo manda cuando supera la demanda del plazo, y el techo redondea hacia arriba', function () {
    // Consumo 10 → diario 0.11; plazo 4 → techo(0.44) = 1; mínimo 8 → punto 8. Cobertura techo(3.3) = 4.
    $item = roItem('Mascarillas', '13', '8');
    roLink(roSupplier('Proveedor', '4'), $item);
    roConsume($item, '10');

    [$s] = $this->reorder->suggestions();

    expect($s['daily_usage'])->toBe('0.11')
        ->and($s['reorder_point'])->toBe('8.00')
        ->and($s['stock_quantity'])->toBe('3.00')
        ->and($s['suggested_quantity'])->toBe('9.00')
        ->and($s['unit_price'])->toBeNull();
});

test('se omiten artículos sin consumo reciente, sin proveedor, inactivos o con stock suficiente', function () {
    $supplier = roSupplier('Proveedor', '10');

    $old = roItem('Consumo antiguo', '50', '40');
    roLink($supplier, $old);
    roConsume($old, '20', 91);

    $noLink = roItem('Sin proveedor', '50', '40');
    roConsume($noLink, '20');

    $enough = roItem('Con stock', '100', '5');
    roLink($supplier, $enough);
    roConsume($enough, '9');

    $inactive = roItem('Inactivo', '50', '40');
    roLink($supplier, $inactive);
    roConsume($inactive, '20');
    app(InventoryService::class)->setActive($inactive->fresh(), false);

    $zeroPoint = roItem('Punto cero', '0', '0');
    roLink(roSupplier('Sin plazo', null), $zeroPoint);
    StockMovement::query()->forceCreate([
        'clinic_id' => $this->admin->clinic_id, 'inventory_item_id' => $zeroPoint->id, 'delta' => '-1', 'reason' => 'consumption', 'created_at' => now(),
    ]);

    expect($this->reorder->suggestions())->toBe([]);
});

test('lo pendiente en órdenes abiertas cuenta como en camino; canceladas y recibidas no', function () {
    $item = roItem('Guantes', '100', '5');
    $supplier = roSupplier('Proveedor', '15');
    roLink($supplier, $item, '2');
    roConsume($item, '90');
    $orders = app(PurchaseOrderService::class);

    $cancelled = $orders->create(['supplier_id' => $supplier, 'lines' => [['inventory_item_id' => $item->id, 'quantity_ordered' => '50']]]);
    $orders->transition($cancelled, 'cancelled');

    expect($this->reorder->suggestions()[0]['on_order'])->toBe('0.00');

    $open = $orders->create(['supplier_id' => $supplier, 'lines' => [['inventory_item_id' => $item->id, 'quantity_ordered' => '4']]]);
    $open = $orders->transition($open, 'sent');
    $orders->receive($open, [['purchase_order_line_id' => $open->lines()->first()->id, 'quantity_received' => '1', 'quality' => 'good']]);

    // Stock 11 (10 + 1 recibido), en camino 3 → disponible 14 < 15: sugiere 15 + 30 − 14 = 31.
    [$s] = $this->reorder->suggestions();
    expect($s['stock_quantity'])->toBe('11.00')
        ->and($s['on_order'])->toBe('3.00')
        ->and($s['suggested_quantity'])->toBe('31.00');

    $orders->receive($open->fresh(), [['purchase_order_line_id' => $open->lines()->first()->id, 'quantity_received' => '3', 'quality' => 'good']]);
    // Recibida por completo: deja de contar como en camino; stock 14 < 15 → sugiere 15 + 30 − 14 = 31.
    [$s] = $this->reorder->suggestions();
    expect($open->fresh()->status)->toBe(PurchaseOrderStatus::Received)
        ->and($s['stock_quantity'])->toBe('14.00')
        ->and($s['on_order'])->toBe('0.00')
        ->and($s['suggested_quantity'])->toBe('31.00');
});

test('el proveedor preferido gana; si no hay, el primero por nombre; vínculos y contactos inactivos no cuentan', function () {
    $item = roItem('Guantes', '20', '15');
    roConsume($item, '10');

    $zeta = roSupplier('Zeta Insumos');
    $alfa = roSupplier('Alfa Dental');
    roLink($zeta, $item, '9');
    roLink($alfa, $item, '8');

    expect($this->reorder->suggestions()[0]['supplier_name'])->toBe('Alfa Dental');

    $pref = roSupplier('Preferido SAC', '0', true);
    roLink($pref, $item, '7');
    expect($this->reorder->suggestions()[0]['supplier_name'])->toBe('Preferido SAC');

    app(SupplierService::class)->setActive(app(SupplierService::class)->find($pref), false);
    expect($this->reorder->suggestions()[0]['supplier_name'])->toBe('Alfa Dental');

    $link = SupplierItem::query()->where('supplier_id', $alfa)->sole();
    app(SupplierItemService::class)->deactivate($link);
    expect($this->reorder->suggestions()[0]['supplier_name'])->toBe('Zeta Insumos');
});

test('generar crea un borrador por proveedor con la cantidad y el precio sugeridos', function () {
    $a = roItem('Guantes', '20', '15');
    $b = roItem('Mascarillas', '20', '15');
    $c = roItem('Algodón', '20', '15');
    $s1 = roSupplier('Proveedor Uno');
    $s2 = roSupplier('Proveedor Dos');
    roLink($s1, $a, '10');
    roLink($s1, $b, '4');
    roLink($s2, $c, '1.5');
    foreach ([$a, $b, $c] as $i) {
        roConsume($i, '10');
    }

    $byItem = collect($this->reorder->suggestions())->keyBy('inventory_item_id');
    $orders = $this->reorder->generateOrders([$a->id, $b->id, $c->id], $this->admin->id);

    expect($orders)->toHaveCount(2)
        ->and(PurchaseOrder::query()->count())->toBe(2);

    $first = PurchaseOrder::query()->where('supplier_id', $s1)->with('lines')->sole();
    expect($first->status)->toBe(PurchaseOrderStatus::Draft)
        ->and($first->notes)->toBe('Sugerencias de reposición')
        ->and($first->created_by)->toBe($this->admin->id)
        ->and($first->lines)->toHaveCount(2)
        ->and((string) $first->lines->firstWhere('inventory_item_id', $a->id)->quantity_ordered)->toBe($byItem[$a->id]['suggested_quantity'])
        ->and((string) $first->lines->firstWhere('inventory_item_id', $a->id)->unit_price)->toBe('10.00');

    // Lo ya pedido cuenta como en camino: ya no se sugiere de nuevo.
    expect($this->reorder->suggestions())->toBe([]);
});

test('generar falla si algún artículo no tiene sugerencia vigente o no se eligió nada', function () {
    $a = roItem('Guantes', '20', '15');
    roLink(roSupplier('Proveedor'), $a);
    roConsume($a, '10');
    $without = roItem('Sin consumo', '50');

    expect(fn () => $this->reorder->generateOrders([$a->id, $without->id]))->toThrow(ValidationException::class, 'ya no tiene sugerencia')
        ->and(fn () => $this->reorder->generateOrders([]))->toThrow(ValidationException::class, 'Elige al menos una sugerencia.')
        ->and(PurchaseOrder::query()->count())->toBe(0);
});

test('las sugerencias no mezclan clínicas', function () {
    $a = roItem('Guantes', '20', '15');
    roLink(roSupplier('Proveedor'), $a);
    roConsume($a, '10');

    $other = Clinic::query()->create(['trade_name' => 'Otra clínica']);
    $this->actingAs(User::factory()->create(['clinic_id' => $other->id])->assignRole(UserRole::Admin->value));

    expect(app(InventoryReorderService::class)->suggestions())->toBe([])
        ->and(fn () => app(InventoryReorderService::class)->generateOrders([$a->id]))->toThrow(ValidationException::class);
});

test('la pantalla lista, elige y genera; el odontólogo solo consulta; sin permiso no entra', function () {
    $a = roItem('Guantes de nitrilo', '20', '15');
    roLink(roSupplier('Distribuidora Dental Lima'), $a, '3');
    roConsume($a, '10');

    Volt::test('pages.purchase-orders.reorder')
        ->assertSee('Guantes de nitrilo')
        ->assertSee('Distribuidora Dental Lima')
        ->call('generate')
        ->assertHasErrors(['selection'])
        ->call('toggleAll')
        ->assertSet('selected', [(string) $a->id])
        ->call('generate')
        ->assertHasNoErrors()
        ->assertSee('Se creó un borrador por proveedor')
        ->assertSee('Nada que reponer por ahora');

    expect(PurchaseOrder::query()->count())->toBe(1);

    $dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->actingAs($dentist);
    $this->get(route('purchase-orders.reorder'))->assertOk()->assertDontSee('data-testid="generar-borradores"', false);
    Volt::test('pages.purchase-orders.reorder')->call('generate')->assertForbidden();

    $this->actingAs(User::factory()->create());
    $this->get(route('purchase-orders.reorder'))->assertForbidden();
});

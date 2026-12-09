<?php

use App\Enums\PurchaseOrderStatus;
use App\Enums\StockMovementReason;
use App\Enums\UserRole;
use App\Models\Clinic;
use App\Models\Contact;
use App\Models\InventoryItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseReceipt;
use App\Models\PurchaseReceiptLine;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\ContactService;
use App\Services\PurchaseOrderPdfService;
use App\Services\PurchaseOrderService;
use App\Services\SupplierService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\Permissions\InventoryPermissionsSeeder;
use Database\Seeders\Permissions\PurchaseOrdersPermissionsSeeder;
use Database\Seeders\Permissions\SuppliersPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(InventoryPermissionsSeeder::class);
    $this->seed(SuppliersPermissionsSeeder::class);
    $this->seed(PurchaseOrdersPermissionsSeeder::class);

    $this->admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->actingAs($this->admin);
    $this->orders = app(PurchaseOrderService::class);
});

function poSupplier(string $name = 'Distribuidora Dental Lima'): int
{
    return app(SupplierService::class)->create([
        'name' => $name, 'phone' => '', 'email' => '', 'address' => '', 'notes' => '',
        'website' => '', 'payment_terms' => '', 'lead_time_days' => '3', 'is_preferred' => false,
    ])->id;
}

function poItem(string $name = 'Guantes de nitrilo', string $stock = '0'): InventoryItem
{
    $item = new InventoryItem(['name' => $name, 'category' => 'consumables', 'unit' => 'cajas', 'stock_quantity' => $stock, 'min_quantity' => '0']);
    $item->save();

    return $item;
}

/** @param  list<array{0: InventoryItem, 1: string, 2?: string|null}>  $lines */
function poCreate(int $supplierId, array $lines, string $status = 'draft'): PurchaseOrder
{
    $order = app(PurchaseOrderService::class)->create([
        'supplier_id' => $supplierId,
        'expected_date' => '2026-12-20',
        'notes' => 'Entregar en recepción',
        'lines' => array_map(fn (array $l): array => [
            'inventory_item_id' => $l[0]->id, 'quantity_ordered' => $l[1], 'unit_price' => $l[2] ?? null,
        ], $lines),
    ], auth()->id());

    foreach (match ($status) {
        'sent' => ['sent'],
        'confirmed' => ['sent', 'confirmed'],
        'cancelled' => ['cancelled'],
        default => [],
    } as $to) {
        $order = app(PurchaseOrderService::class)->transition($order, $to);
    }

    return $order->fresh(['lines']);
}

// --- Alta -------------------------------------------------------------------

test('crear una orden la deja en borrador con sus líneas, precio copiado y total', function () {
    $supplier = poSupplier();
    $gloves = poItem();
    $masks = poItem('Mascarillas');

    $order = poCreate($supplier, [[$gloves, '10', '12.50'], [$masks, '2.5', null]]);

    expect($order->status)->toBe(PurchaseOrderStatus::Draft)
        ->and($order->clinic_id)->toBe($this->admin->clinic_id)
        ->and($order->created_by)->toBe($this->admin->id)
        ->and($order->expected_date?->format('Y-m-d'))->toBe('2026-12-20')
        ->and($order->lines)->toHaveCount(2)
        ->and((string) $order->lines[0]->quantity_ordered)->toBe('10.00')
        ->and((string) $order->lines[0]->quantity_received)->toBe('0.00')
        ->and((string) $order->lines[0]->unit_price)->toBe('12.50')
        ->and($order->lines[1]->unit_price)->toBeNull()
        ->and((string) $order->total())->toBe('125.00')
        ->and(PurchaseOrderService::number($order))->toBe('OC-'.str_pad((string) $order->id, 6, '0', STR_PAD_LEFT));
});

test('crear valida proveedor, líneas, duplicados y cantidades', function () {
    $supplier = poSupplier();
    $item = poItem();
    $lab = app(ContactService::class)->create(['name' => 'Laboratorio Sonrisa', 'contact_type' => 'lab']);

    $base = ['supplier_id' => $supplier, 'lines' => [['inventory_item_id' => $item->id, 'quantity_ordered' => '1']]];

    expect(fn () => $this->orders->create([...$base, 'lines' => []]))->toThrow(ValidationException::class, 'Añade al menos una línea.')
        ->and(fn () => $this->orders->create([...$base, 'supplier_id' => $lab->id]))->toThrow(ValidationException::class, 'El proveedor elegido no existe en este consultorio.')
        ->and(fn () => $this->orders->create([...$base, 'lines' => [
            ['inventory_item_id' => $item->id, 'quantity_ordered' => '1'],
            ['inventory_item_id' => $item->id, 'quantity_ordered' => '2'],
        ]]))->toThrow(ValidationException::class, 'Un artículo no puede repetirse en la misma orden.')
        ->and(fn () => $this->orders->create([...$base, 'lines' => [['inventory_item_id' => $item->id, 'quantity_ordered' => '0']]]))->toThrow(ValidationException::class, 'La cantidad debe ser mayor que cero.')
        ->and(fn () => $this->orders->create([...$base, 'lines' => [['inventory_item_id' => $item->id, 'quantity_ordered' => '1', 'unit_price' => '-1']]]))->toThrow(ValidationException::class, 'El precio no puede ser negativo.')
        ->and(fn () => $this->orders->create([...$base, 'lines' => [['inventory_item_id' => 999999, 'quantity_ordered' => '1']]]))->toThrow(ValidationException::class, 'Algún artículo no existe');

    expect(PurchaseOrder::query()->count())->toBe(0);
});

test('no se puede pedir a un proveedor ni artículo de otra clínica', function () {
    $other = Clinic::query()->create(['trade_name' => 'Otra clínica']);
    $foreignAdmin = User::factory()->create(['clinic_id' => $other->id])->assignRole(UserRole::Admin->value);
    $this->actingAs($foreignAdmin);
    $foreignSupplier = poSupplier('Proveedor ajeno');
    $foreignItem = poItem('Artículo ajeno');

    $this->actingAs($this->admin);
    $mine = poSupplier();
    $myItem = poItem();

    expect(fn () => $this->orders->create(['supplier_id' => $foreignSupplier, 'lines' => [['inventory_item_id' => $myItem->id, 'quantity_ordered' => '1']]]))
        ->toThrow(ValidationException::class, 'El proveedor elegido no existe')
        ->and(fn () => $this->orders->create(['supplier_id' => $mine, 'lines' => [['inventory_item_id' => $foreignItem->id, 'quantity_ordered' => '1']]]))
        ->toThrow(ValidationException::class, 'Algún artículo no existe');
});

// --- Estados ----------------------------------------------------------------

test('la matriz de estados es la de la referencia', function () {
    $expected = [
        'draft' => ['sent', 'cancelled'],
        'sent' => ['draft', 'confirmed', 'cancelled'],
        'confirmed' => ['cancelled'],
        'received' => [],
        'cancelled' => [],
    ];

    foreach (PurchaseOrderStatus::cases() as $from) {
        expect(array_map(fn ($s) => $s->value, $from->allowedTransitions()))->toBe($expected[$from->value]);
    }
});

test('transiciones válidas avanzan y las inválidas se rechazan; recibida nunca a mano', function () {
    $order = poCreate(poSupplier(), [[poItem(), '5']]);

    expect(fn () => $this->orders->transition($order, 'confirmed'))->toThrow(ValidationException::class, 'No se puede pasar de «Borrador» a «Confirmada».')
        ->and(fn () => $this->orders->transition($order, 'received'))->toThrow(ValidationException::class)
        ->and(fn () => $this->orders->transition($order, 'inventado'))->toThrow(ValidationException::class, 'Estado desconocido.');

    $order = $this->orders->transition($order, 'sent');
    expect($order->status)->toBe(PurchaseOrderStatus::Sent);
    $order = $this->orders->transition($order, 'draft');
    expect($order->status)->toBe(PurchaseOrderStatus::Draft);
    $order = $this->orders->transition($order, 'sent');
    $order = $this->orders->transition($order, 'confirmed');
    expect(fn () => $this->orders->transition($order, 'sent'))->toThrow(ValidationException::class);
    $order = $this->orders->transition($order, 'cancelled');
    expect($order->status)->toBe(PurchaseOrderStatus::Cancelled)
        ->and(fn () => $this->orders->transition($order, 'draft'))->toThrow(ValidationException::class);
});

test('fecha prevista y notas se editan salvo en una orden recibida', function () {
    $item = poItem();
    $order = poCreate(poSupplier(), [[$item, '2']], 'sent');

    $this->orders->update($order, ['expected_date' => '', 'notes' => '  Llamar antes  ']);
    expect($order->fresh()->expected_date)->toBeNull()->and($order->fresh()->notes)->toBe('Llamar antes');

    $line = $order->lines->first();
    $this->orders->receive($order, [['purchase_order_line_id' => $line->id, 'quantity_received' => '2', 'quality' => 'good']]);

    expect(fn () => $this->orders->update($order->fresh(), ['notes' => 'x']))
        ->toThrow(ValidationException::class, 'Una orden recibida ya no se puede editar.');
});

// --- Recepción --------------------------------------------------------------

test('solo se recibe una orden enviada o confirmada', function () {
    $item = poItem();
    $draft = poCreate(poSupplier(), [[$item, '2']]);
    $entry = [['purchase_order_line_id' => $draft->lines->first()->id, 'quantity_received' => '1', 'quality' => 'good']];

    expect(fn () => $this->orders->receive($draft, $entry))->toThrow(ValidationException::class, 'no se puede recibir');

    $cancelled = poCreate(poSupplier('Otro proveedor'), [[$item, '2']], 'cancelled');
    expect(fn () => $this->orders->receive($cancelled, [['purchase_order_line_id' => $cancelled->lines->first()->id, 'quantity_received' => '1', 'quality' => 'good']]))
        ->toThrow(ValidationException::class, 'no se puede recibir');

    expect((string) $item->fresh()->stock_quantity)->toBe('0.00');
});

test('recepción parcial con rechazadas: solo las buenas suman stock y la línea sigue abierta', function () {
    $gloves = poItem('Guantes de nitrilo', '3');
    $masks = poItem('Mascarillas');
    $order = poCreate(poSupplier(), [[$gloves, '10', '5'], [$masks, '4']], 'confirmed');
    [$gl, $ml] = [$order->lines[0], $order->lines[1]];

    $receipt = $this->orders->receive($order, [
        ['purchase_order_line_id' => $gl->id, 'quantity_received' => '6', 'quality' => 'good'],
        ['purchase_order_line_id' => $gl->id, 'quantity_received' => '2', 'quality' => 'rejected'],
    ], $this->admin->id);

    expect((string) $gloves->fresh()->stock_quantity)->toBe('9.00')
        ->and((string) $gl->fresh()->quantity_received)->toBe('6.00')
        ->and($order->fresh()->status)->toBe(PurchaseOrderStatus::Confirmed)
        ->and($receipt->lines)->toHaveCount(2)
        ->and($receipt->received_by)->toBe($this->admin->id)
        ->and($receipt->lines->pluck('quality')->all())->toBe([PurchaseReceiptLine::QUALITY_GOOD, PurchaseReceiptLine::QUALITY_REJECTED]);

    $movement = StockMovement::query()->where('reason', StockMovementReason::PurchaseReceipt->value)->sole();
    expect((string) $movement->delta)->toBe('6.00')
        ->and($movement->inventory_item_id)->toBe($gloves->id)
        ->and($movement->reference_type)->toBe('purchase_receipt')
        ->and($movement->reference_id)->toBe($receipt->id)
        ->and($movement->created_by)->toBe($this->admin->id)
        ->and($movement->reason->label())->toBe('Recepción de compra');
});

test('recibir más de lo pedido se rechaza (también con rechazadas) y no deja nada a medias', function () {
    $item = poItem();
    $order = poCreate(poSupplier(), [[$item, '5']], 'sent');
    $line = $order->lines->first();

    expect(fn () => $this->orders->receive($order, [['purchase_order_line_id' => $line->id, 'quantity_received' => '6', 'quality' => 'good']]))
        ->toThrow(ValidationException::class, 'supera lo pedido');

    // 4 buenas + 2 rechazadas = 6 > 5: falla toda la entrega, incluidas las 4 buenas.
    expect(fn () => $this->orders->receive($order, [
        ['purchase_order_line_id' => $line->id, 'quantity_received' => '4', 'quality' => 'good'],
        ['purchase_order_line_id' => $line->id, 'quantity_received' => '2', 'quality' => 'rejected'],
    ]))->toThrow(ValidationException::class, 'supera lo pedido');

    expect((string) $item->fresh()->stock_quantity)->toBe('0.00')
        ->and((string) $line->fresh()->quantity_received)->toBe('0.00')
        ->and(StockMovement::query()->where('reason', 'purchase_receipt')->count())->toBe(0)
        ->and(PurchaseReceipt::query()->count())->toBe(0);
});

test('una línea de otra orden o cantidades inválidas se rechazan', function () {
    $item = poItem();
    $order = poCreate(poSupplier(), [[$item, '5']], 'sent');
    $other = poCreate(poSupplier('Otro'), [[$item, '5']], 'sent');

    expect(fn () => $this->orders->receive($order, [['purchase_order_line_id' => $other->lines->first()->id, 'quantity_received' => '1', 'quality' => 'good']]))
        ->toThrow(ValidationException::class, 'no pertenece a esta orden')
        ->and(fn () => $this->orders->receive($order, [['purchase_order_line_id' => $order->lines->first()->id, 'quantity_received' => '0', 'quality' => 'good']]))
        ->toThrow(ValidationException::class, 'mayor que cero')
        ->and(fn () => $this->orders->receive($order, [['purchase_order_line_id' => $order->lines->first()->id, 'quantity_received' => '1', 'quality' => 'regular']]))
        ->toThrow(ValidationException::class)
        ->and(fn () => $this->orders->receive($order, []))
        ->toThrow(ValidationException::class);
});

test('la entrega que completa todas las líneas marca la orden como recibida', function () {
    $a = poItem('A');
    $b = poItem('B');
    $order = poCreate(poSupplier(), [[$a, '3'], [$b, '2']], 'sent');
    [$la, $lb] = [$order->lines[0], $order->lines[1]];

    $this->orders->receive($order, [['purchase_order_line_id' => $la->id, 'quantity_received' => '3', 'quality' => 'good']]);
    expect($order->fresh()->status)->toBe(PurchaseOrderStatus::Sent)->and($order->fresh()->received_at)->toBeNull();

    $this->orders->receive($order, [
        ['purchase_order_line_id' => $lb->id, 'quantity_received' => '1', 'quality' => 'rejected'],
        ['purchase_order_line_id' => $lb->id, 'quantity_received' => '1', 'quality' => 'good'],
    ]);
    expect($order->fresh()->status)->toBe(PurchaseOrderStatus::Sent);

    $this->orders->receive($order, [['purchase_order_line_id' => $lb->id, 'quantity_received' => '1', 'quality' => 'good']]);
    $fresh = $order->fresh();

    expect($fresh->status)->toBe(PurchaseOrderStatus::Received)
        ->and($fresh->received_at)->not->toBeNull()
        ->and($fresh->receipts)->toHaveCount(3)
        ->and((string) $b->fresh()->stock_quantity)->toBe('2.00')
        ->and(fn () => $this->orders->receive($fresh, [['purchase_order_line_id' => $la->id, 'quantity_received' => '1', 'quality' => 'good']]))
        ->toThrow(ValidationException::class, 'no se puede recibir');
});

// --- Listado, aislamiento y PDF --------------------------------------------

test('el listado filtra por estado y proveedor y aísla por clínica', function () {
    $s1 = poSupplier('Proveedor Uno');
    $s2 = poSupplier('Proveedor Dos');
    $item = poItem();
    poCreate($s1, [[$item, '1']]);
    poCreate($s1, [[$item, '1']], 'sent');
    poCreate($s2, [[$item, '1']], 'sent');

    expect($this->orders->list()->total())->toBe(3)
        ->and($this->orders->list(PurchaseOrderStatus::Sent)->total())->toBe(2)
        ->and($this->orders->list(null, $s1)->total())->toBe(2)
        ->and($this->orders->list(PurchaseOrderStatus::Sent, $s2)->total())->toBe(1);

    $other = Clinic::query()->create(['trade_name' => 'Otra clínica']);
    $foreign = User::factory()->create(['clinic_id' => $other->id])->assignRole(UserRole::Admin->value);
    $this->actingAs($foreign);

    $anyId = PurchaseOrder::query()->withoutGlobalScope('clinic')->value('id');
    expect($this->orders->list()->total())->toBe(0)
        ->and(fn () => $this->orders->find($anyId))->toThrow(ModelNotFoundException::class);
    $this->get(route('purchase-orders.pdf', $anyId))->assertNotFound();
});

test('el PDF muestra proveedor, líneas, total en soles y marca de borrador', function () {
    $order = poCreate(poSupplier(), [[poItem(), '4', '1250.5']]);
    $html = app(PurchaseOrderPdfService::class)->html($order);

    expect($html)->toContain('Orden de compra '.PurchaseOrderService::number($order))
        ->toContain('Distribuidora Dental Lima')
        ->toContain('Guantes de nitrilo')
        ->toContain('S/ 5,002.00')
        ->toContain('BORRADOR')
        ->toContain('20/12/2026')
        ->toContain('Entregar en recepción');

    $this->get(route('purchase-orders.pdf', $order))->assertOk()->assertHeader('content-type', 'application/pdf');

    $sent = $this->orders->transition($order, 'sent');
    expect(app(PurchaseOrderPdfService::class)->html($sent))->not->toContain('BORRADOR');
});

// --- Permisos y pantalla ----------------------------------------------------

test('permisos por rol como la referencia', function () {
    $dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $receptionist = User::factory()->create()->assignRole(UserRole::Receptionist->value);
    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);

    expect($dentist->can('purchase_orders.view'))->toBeTrue()
        ->and($dentist->can('inventory_reorder.view'))->toBeTrue()
        ->and($dentist->can('purchase_orders.manage'))->toBeFalse()
        ->and($dentist->can('inventory_reorder.manage'))->toBeFalse()
        ->and($receptionist->can('purchase_orders.manage'))->toBeTrue()
        ->and($receptionist->can('inventory_reorder.manage'))->toBeTrue()
        ->and($assistant->can('purchase_orders.manage'))->toBeTrue()
        ->and($assistant->can('inventory_reorder.manage'))->toBeTrue();
});

test('el odontólogo ve las órdenes pero no puede crear ni recibir; sin permiso no entra', function () {
    $order = poCreate(poSupplier(), [[poItem(), '2']], 'sent');

    $dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->actingAs($dentist);
    $this->get(route('purchase-orders.index'))->assertOk()
        ->assertSee(PurchaseOrderService::number($order))
        ->assertDontSee('data-testid="nueva-orden"', false);
    Volt::test('pages.purchase-orders.index')->call('openCreate')->assertForbidden();
    Volt::test('pages.purchase-orders.index')->call('openReceive', $order->id)->assertForbidden();
    Volt::test('pages.purchase-orders.index')->call('openOrder', $order->id)->call('transition', 'confirmed')->assertForbidden();

    $this->actingAs(User::factory()->create());
    $this->get(route('purchase-orders.index'))->assertForbidden();
    $this->get(route('purchase-orders.pdf', $order))->assertForbidden();
});

test('la pantalla crea una orden, cambia su estado y registra una entrega', function () {
    $supplier = poSupplier();
    $item = poItem();

    Volt::test('pages.purchase-orders.index')
        ->call('openCreate')
        ->set('form.supplier_id', (string) $supplier)
        ->set('form.expected_date', '2026-12-24')
        ->set('form.lines.0.inventory_item_id', (string) $item->id)
        ->set('form.lines.0.quantity_ordered', '8')
        ->set('form.lines.0.unit_price', '3.5')
        ->call('addLine')
        ->call('create')
        ->assertHasNoErrors()
        ->assertSee('creada en borrador')
        ->assertSee('S/ 28.00');

    $order = PurchaseOrder::query()->sole();
    expect($order->lines)->toHaveCount(1);

    $component = Volt::test('pages.purchase-orders.index')
        ->call('openOrder', $order->id)
        ->call('transition', 'confirmed')
        ->assertHasErrors(['status'])
        ->call('transition', 'sent')
        ->assertHasNoErrors()
        ->assertSee('Estado actualizado: Enviada.')
        ->call('openReceive', $order->id)
        ->set('receive.'.$order->lines->first()->id.'.good', '5')
        ->set('receive.'.$order->lines->first()->id.'.rejected', '1')
        ->call('submitReceive')
        ->assertHasNoErrors()
        ->assertSee('Entrega registrada');

    expect((string) $item->fresh()->stock_quantity)->toBe('5.00')
        ->and($order->fresh()->status)->toBe(PurchaseOrderStatus::Sent);

    $component->call('openReceive', $order->id)
        ->set('receive.'.$order->lines->first()->id.'.good', '9')
        ->call('submitReceive')
        ->assertHasErrors(['receive']);

    Volt::test('pages.purchase-orders.index')
        ->set('status', 'received')
        ->assertSee('No hay órdenes de compra con estos filtros')
        ->set('status', 'sent')
        ->assertSee(PurchaseOrderService::number($order));
});

test('la pantalla exige al menos una línea con artículo', function () {
    Volt::test('pages.purchase-orders.index')
        ->call('openCreate')
        ->set('form.supplier_id', (string) poSupplier())
        ->call('create')
        ->assertHasErrors(['form.lines']);

    expect(PurchaseOrder::query()->count())->toBe(0);
});

test('el seed completo registra los permisos y el menú enlaza Pedidos de compra', function () {
    $this->seed(DatabaseSeeder::class);
    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);
    $noPerm = User::factory()->create();

    expect($assistant->can('purchase_orders.manage'))->toBeTrue();

    $this->actingAs($assistant)->get(route('dashboard'))->assertOk()
        ->assertSee('href="'.route('purchase-orders.index').'"', false);
    $this->actingAs($noPerm)->get(route('dashboard'))->assertOk()
        ->assertDontSee('href="'.route('purchase-orders.index').'"', false);
});

test('un contacto proveedor sin ficha también puede recibir órdenes (como DentalPin)', function () {
    $contact = app(ContactService::class)->create(['name' => 'Depósito del Centro', 'contact_type' => 'supplier']);
    $order = poCreate($contact->id, [[poItem(), '1']]);

    expect($order->supplier)->toBeInstanceOf(Contact::class)
        ->and($order->supplier->name)->toBe('Depósito del Centro');
});

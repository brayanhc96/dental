<?php

use App\Enums\InventoryCategory;
use App\Enums\StockMovementReason;
use App\Enums\UserRole;
use App\Events\InventoryStockLow;
use App\Models\Clinic;
use App\Models\InventoryItem;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\InventoryService;
use Database\Seeders\Permissions\InventoryPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(InventoryPermissionsSeeder::class);

    $this->admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->actingAs($this->admin);
    $this->inventory = app(InventoryService::class);
});

function itemData(array $overrides = []): array
{
    return array_merge([
        'name' => 'Anestesia lidocaína 2%',
        'category' => InventoryCategory::Consumables->value,
        'unit' => 'cartuchos',
        'stock_quantity' => '10',
        'min_quantity' => '3',
        'unit_cost' => '2.50',
        'notes' => '',
    ], $overrides);
}

test('crear con stock de apertura deja un movimiento «apertura»', function () {
    $item = $this->inventory->create(itemData());

    expect((string) $item->stock_quantity)->toBe('10.00')
        ->and($item->clinic_id)->toBe($this->admin->clinic_id)
        ->and($item->created_by)->toBe($this->admin->id);

    $movement = StockMovement::query()->sole();
    expect($movement->reason)->toBe(StockMovementReason::Initial)
        ->and((string) $movement->delta)->toBe('10.00')
        ->and($movement->created_by)->toBe($this->admin->id);
});

test('crear con stock cero no deja movimiento', function () {
    $this->inventory->create(itemData(['stock_quantity' => '0']));

    expect(StockMovement::query()->count())->toBe(0);
});

test('valida nombre, categoría y cantidades no negativas', function () {
    expect(fn () => $this->inventory->create(itemData(['name' => '', 'category' => 'inventada', 'stock_quantity' => '-1', 'min_quantity' => '-2'])))
        ->toThrow(ValidationException::class);

    try {
        $this->inventory->create(itemData(['name' => '', 'category' => 'inventada', 'stock_quantity' => '-1', 'min_quantity' => '-2', 'unit_cost' => '-1']));
    } catch (ValidationException $e) {
        expect(array_keys($e->errors()))->toEqualCanonicalizing(['name', 'category', 'stock_quantity', 'min_quantity', 'unit_cost']);
    }
});

test('ajuste relativo suma o resta y queda en el historial con motivo y nota', function () {
    $item = $this->inventory->create(itemData());

    $this->inventory->adjust($item, '5', StockMovementReason::Restock->value, 'Compra proveedor');
    $item = $this->inventory->adjust($item->fresh(), '-2.5', StockMovementReason::Consumption->value);

    expect((string) $item->stock_quantity)->toBe('12.50');

    $last = StockMovement::query()->latest('id')->first();
    expect($last->reason)->toBe(StockMovementReason::Consumption)
        ->and((string) $last->delta)->toBe('-2.50');
    expect(StockMovement::query()->where('note', 'Compra proveedor')->exists())->toBeTrue();
});

test('un ajuste que deja el stock en negativo se rechaza y no cambia nada', function () {
    $item = $this->inventory->create(itemData(['stock_quantity' => '2']));

    expect(fn () => $this->inventory->adjust($item, '-3', StockMovementReason::Adjustment->value))
        ->toThrow(ValidationException::class, 'El ajuste dejaría el stock por debajo de cero.');

    expect((string) $item->fresh()->stock_quantity)->toBe('2.00')
        ->and(StockMovement::query()->count())->toBe(1);
});

test('ajuste en cero o con motivo «apertura» se rechaza', function () {
    $item = $this->inventory->create(itemData());

    expect(fn () => $this->inventory->adjust($item, '0', StockMovementReason::Adjustment->value))->toThrow(ValidationException::class);
    expect(fn () => $this->inventory->adjust($item, '1', StockMovementReason::Initial->value))->toThrow(ValidationException::class);
});

test('cambiar el stock al editar queda como «corrección»', function () {
    $item = $this->inventory->create(itemData());

    $this->inventory->update($item, itemData(['stock_quantity' => '7']));

    $correction = StockMovement::query()->where('reason', StockMovementReason::Correction->value)->sole();
    expect((string) $correction->delta)->toBe('-3.00')
        ->and((string) $item->fresh()->stock_quantity)->toBe('7.00');
});

test('editar sin cambiar el stock no agrega movimientos', function () {
    $item = $this->inventory->create(itemData());

    $this->inventory->update($item, itemData(['name' => 'Lidocaína', 'stock_quantity' => '10.00']));

    expect(StockMovement::query()->count())->toBe(1)
        ->and($item->fresh()->name)->toBe('Lidocaína');
});

test('stock bajo es stock ≤ mínimo y avisa una sola vez al cruzar', function () {
    Event::fake([InventoryStockLow::class]);

    $item = $this->inventory->create(itemData(['stock_quantity' => '5', 'min_quantity' => '3']));
    expect($item->isLowStock())->toBeFalse();

    $item = $this->inventory->adjust($item, '-2', StockMovementReason::Consumption->value);
    expect($item->isLowStock())->toBeTrue();

    $this->inventory->adjust($item->fresh(), '-1', StockMovementReason::Consumption->value);

    Event::assertDispatchedTimes(InventoryStockLow::class, 1);
});

test('subir el mínimo por encima del stock también avisa', function () {
    Event::fake([InventoryStockLow::class]);
    $item = $this->inventory->create(itemData(['stock_quantity' => '5', 'min_quantity' => '1']));

    $this->inventory->update($item, itemData(['stock_quantity' => '5', 'min_quantity' => '8']));

    Event::assertDispatched(InventoryStockLow::class, fn (InventoryStockLow $e) => $e->itemId === $item->id);
});

test('no se borra un artículo con historial; sin historial sí', function () {
    $withHistory = $this->inventory->create(itemData());
    $empty = $this->inventory->create(itemData(['name' => 'Guantes', 'stock_quantity' => '0']));

    expect(fn () => $this->inventory->delete($withHistory))->toThrow(ValidationException::class);
    $this->inventory->delete($empty);

    expect(InventoryItem::query()->pluck('name')->all())->toBe(['Anestesia lidocaína 2%']);
});

test('valor del stock: solo activos con costo; cuenta los que no tienen costo', function () {
    $this->inventory->create(itemData(['stock_quantity' => '4', 'unit_cost' => '2.50']));
    $this->inventory->create(itemData(['name' => 'Gasas', 'stock_quantity' => '100', 'unit_cost' => '']));
    $inactive = $this->inventory->create(itemData(['name' => 'Fresas', 'stock_quantity' => '3', 'unit_cost' => '10']));
    $this->inventory->setActive($inactive, false);

    $valuation = $this->inventory->valuation();

    expect((string) $valuation['total'])->toBe('10.00')
        ->and($valuation['valued'])->toBe(1)
        ->and($valuation['unvalued'])->toBe(1);
});

test('valor del stock redondea a céntimos con cantidades decimales', function () {
    $this->inventory->create(itemData(['stock_quantity' => '2.5', 'unit_cost' => '3.33']));

    expect((string) $this->inventory->valuation()['total'])->toBe('8.33');
});

test('consumo automático se recorta en cero y no repite la misma referencia', function () {
    $item = $this->inventory->create(itemData(['stock_quantity' => '1']));

    $first = $this->inventory->applyConsumption($item->clinic_id, [[$item->id, '3']], StockMovement::REFERENCE_TREATMENT, 99, $this->admin->id);
    $again = $this->inventory->applyConsumption($item->clinic_id, [[$item->id, '3']], StockMovement::REFERENCE_TREATMENT, 99, $this->admin->id);

    expect($first[0]['applied'])->toBe('-1.00')
        ->and($again[0]['applied'])->toBe('0.00')
        ->and((string) $item->fresh()->stock_quantity)->toBe('0.00')
        ->and(StockMovement::query()->where('reason', 'consumption')->count())->toBe(1);
});

test('el inventario de otra clínica no se ve ni se ajusta', function () {
    $other = Clinic::query()->create(['trade_name' => 'Otra clínica']);
    $foreign = new InventoryItem(itemData(['category' => InventoryCategory::Other]));
    $foreign->clinic_id = $other->id;
    $foreign->stock_quantity = '9';
    $foreign->save();

    expect(InventoryItem::query()->count())->toBe(0);

    [$updated] = $this->inventory->applyMovement($this->admin->clinic_id, $foreign->id, '-1', StockMovementReason::Adjustment);
    expect($updated)->toBeNull()
        ->and((string) InventoryItem::withoutGlobalScope('clinic')->find($foreign->id)->stock_quantity)->toBe('9.00');
});

test('pantalla: el administrador añade, ajusta y ve movimientos', function () {
    $component = Volt::test('pages.inventory.index')
        ->call('openCreate')
        ->set('form', itemData())
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Anestesia lidocaína 2%')
        ->assertSee('S/ 25.00');

    $item = InventoryItem::query()->sole();

    $component->call('step', $item->id, -1)
        ->call('openAdjust', $item->id)
        ->set('adjust', ['delta' => '-20', 'reason' => 'adjustment', 'note' => ''])
        ->call('applyAdjust')
        ->assertHasErrors(['adjust.delta'])
        ->set('adjust', ['delta' => '4', 'reason' => 'restock', 'note' => 'Pedido'])
        ->call('applyAdjust')
        ->assertHasNoErrors()
        ->call('showMovements', $item->id)
        ->assertSee('Movimientos de stock')
        ->assertSee('Reposición (entrada)')
        ->assertSee('Pedido');

    expect((string) $item->fresh()->stock_quantity)->toBe('13.00');
});

test('pantalla: filtro solo stock bajo y alerta', function () {
    $this->inventory->create(itemData(['name' => 'Algodón', 'stock_quantity' => '2', 'min_quantity' => '5']));
    $this->inventory->create(itemData(['name' => 'Gasas', 'stock_quantity' => '50', 'min_quantity' => '5']));

    Volt::test('pages.inventory.index')
        ->assertSee('1 artículo llegó a su stock mínimo.')
        ->set('lowStockOnly', true)
        ->assertSee('Algodón')
        ->assertDontSee('Gasas');
});

test('pantalla: eliminar un artículo con historial avisa que hay que desactivarlo', function () {
    $item = $this->inventory->create(itemData());

    Volt::test('pages.inventory.index')
        ->call('confirmDelete', $item->id)
        ->call('delete')
        ->assertSee('Desactívalo para conservar el registro');

    expect(InventoryItem::query()->count())->toBe(1);
});

test('recepción y asistente ven y ajustan el inventario', function (string $role) {
    $item = $this->inventory->create(itemData());
    $user = User::factory()->create()->assignRole($role);
    $this->actingAs($user);

    $this->get(route('inventory.index'))->assertOk();
    Volt::test('pages.inventory.index')->call('step', $item->id, 1)->assertHasNoErrors();

    expect((string) $item->fresh()->stock_quantity)->toBe('11.00');
    expect(StockMovement::query()->latest('id')->first()->created_by)->toBe($user->id);
})->with([UserRole::Receptionist->value, UserRole::Assistant->value, UserRole::Dentist->value]);

test('sin permiso de inventario no entra a la pantalla', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $this->get(route('inventory.index'))->assertForbidden();
});

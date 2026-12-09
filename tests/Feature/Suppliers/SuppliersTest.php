<?php

use App\Enums\ContactType;
use App\Enums\UserRole;
use App\Models\Clinic;
use App\Models\Contact;
use App\Models\InventoryItem;
use App\Models\Supplier;
use App\Models\SupplierItem;
use App\Models\User;
use App\Services\ContactService;
use App\Services\SupplierItemService;
use App\Services\SupplierService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\Permissions\SuppliersPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(SuppliersPermissionsSeeder::class);

    $this->admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->actingAs($this->admin);
    $this->suppliers = app(SupplierService::class);
    $this->links = app(SupplierItemService::class);
});

function supplierData(array $overrides = []): array
{
    return array_merge([
        'name' => 'Distribuidora Dental Lima',
        'phone' => '987654321',
        'email' => 'ventas@distribuidora.test',
        'address' => 'Av. Arequipa 123',
        'notes' => '',
        'website' => 'https://distribuidora.test',
        'payment_terms' => '30 días',
        'lead_time_days' => '3',
        'is_preferred' => true,
    ], $overrides);
}

function makeInventoryItem(string $name = 'Guantes de nitrilo', ?int $clinicId = null): InventoryItem
{
    $item = new InventoryItem(['name' => $name, 'category' => 'consumables', 'unit' => 'cajas']);
    if ($clinicId !== null) {
        $item->clinic_id = $clinicId;
    }
    $item->save();

    return $item;
}

// --- Proveedores ---------------------------------------------------------

test('crear un proveedor crea su contacto «Proveedor» y la ficha con el mismo id', function () {
    $supplier = $this->suppliers->create(supplierData());

    $contact = Contact::query()->findOrFail($supplier->id);

    expect($contact->contact_type)->toBe(ContactType::Supplier)
        ->and($contact->is_active)->toBeTrue()
        ->and($contact->name)->toBe('Distribuidora Dental Lima')
        ->and($contact->clinic_id)->toBe($this->admin->clinic_id)
        ->and($supplier->clinic_id)->toBe($this->admin->clinic_id)
        ->and($supplier->lead_time_days)->toBe(3)
        ->and($supplier->is_preferred)->toBeTrue()
        ->and($supplier->payment_terms)->toBe('30 días')
        ->and($contact->notes)->toBeNull();
});

test('si la ficha falla no queda un contacto huérfano', function () {
    expect(fn () => $this->suppliers->create(supplierData(['lead_time_days' => '-1'])))
        ->toThrow(ValidationException::class, 'El plazo de entrega no puede ser negativo.');
    expect(fn () => $this->suppliers->create(supplierData(['name' => '  '])))
        ->toThrow(ValidationException::class, 'Escribe el nombre del proveedor.');
    expect(fn () => $this->suppliers->create(supplierData(['email' => 'no-es-correo'])))
        ->toThrow(ValidationException::class, 'Escribe un correo válido.');

    expect(Contact::query()->count())->toBe(0)
        ->and(Supplier::query()->count())->toBe(0);
});

test('editar actualiza contacto y ficha a la vez', function () {
    $supplier = $this->suppliers->create(supplierData());

    $this->suppliers->update($supplier, supplierData(['name' => 'Dental Sur', 'phone' => '011234', 'lead_time_days' => '', 'is_preferred' => false]));
    $supplier = $this->suppliers->find($supplier->id);

    expect($supplier->contact->name)->toBe('Dental Sur')
        ->and($supplier->contact->phone)->toBe('011234')
        ->and($supplier->lead_time_days)->toBeNull()
        ->and($supplier->is_preferred)->toBeFalse();
});

test('desactivar es baja lógica: sale del listado por defecto y vuelve con «inactivos»', function () {
    $supplier = $this->suppliers->create(supplierData());
    $this->suppliers->setActive($supplier, false);

    expect(Contact::query()->find($supplier->id)->is_active)->toBeFalse()
        ->and(Supplier::query()->count())->toBe(1)
        ->and($this->suppliers->list()->total())->toBe(0)
        ->and($this->suppliers->list(includeInactive: true)->total())->toBe(1);
});

test('el listado busca por nombre, teléfono o correo, filtra preferidos y ordena por nombre', function () {
    $this->suppliers->create(supplierData(['name' => 'Zeta Insumos', 'phone' => '111', 'email' => 'z@z.test', 'is_preferred' => false]));
    $this->suppliers->create(supplierData(['name' => 'Alfa Dental', 'phone' => '222', 'email' => 'a@a.test', 'notes' => 'implantes']));

    expect($this->suppliers->list()->getCollection()->map(fn ($s) => $s->contact->name)->all())->toBe(['Alfa Dental', 'Zeta Insumos'])
        ->and($this->suppliers->list('zeta')->total())->toBe(1)
        ->and($this->suppliers->list('222')->total())->toBe(1)
        ->and($this->suppliers->list('z@z')->total())->toBe(1)
        ->and($this->suppliers->list('implantes')->total())->toBe(0)
        ->and($this->suppliers->list(preferred: true)->getCollection()->first()->contact->name)->toBe('Alfa Dental')
        ->and($this->suppliers->list(preferred: false)->getCollection()->first()->contact->name)->toBe('Zeta Insumos');
});

test('un contacto que dejó de ser «Proveedor» no aparece como proveedor', function () {
    $supplier = $this->suppliers->create(supplierData());
    app(ContactService::class)->update(Contact::query()->findOrFail($supplier->id), ['name' => 'Ahora laboratorio', 'contact_type' => ContactType::Lab->value]);

    expect($this->suppliers->list()->total())->toBe(0);
    expect(fn () => $this->suppliers->find($supplier->id))->toThrow(ModelNotFoundException::class);
});

test('un proveedor de otra clínica no es visible', function () {
    $supplier = $this->suppliers->create(supplierData());
    $other = Clinic::query()->create(['trade_name' => 'Otra clínica']);
    $foreign = User::factory()->create(['clinic_id' => $other->id])->assignRole(UserRole::Admin->value);

    $this->actingAs($foreign);

    expect($this->suppliers->list()->total())->toBe(0);
    expect(fn () => $this->suppliers->find($supplier->id))->toThrow(ModelNotFoundException::class);
});

// --- Precios por insumo --------------------------------------------------

test('vincular un insumo guarda código y precio', function () {
    $supplier = $this->suppliers->create(supplierData());
    $item = makeInventoryItem();

    $link = $this->links->create(['supplier_id' => (string) $supplier->id, 'inventory_item_id' => (string) $item->id, 'supplier_sku' => 'GN-100', 'price' => '25.50']);

    expect($link->clinic_id)->toBe($this->admin->clinic_id)
        ->and($link->supplier_sku)->toBe('GN-100')
        ->and((string) $link->price)->toBe('25.50')
        ->and($link->is_active)->toBeTrue();
});

test('un par proveedor-insumo activo no se duplica', function () {
    $supplier = $this->suppliers->create(supplierData());
    $item = makeInventoryItem();
    $this->links->create(['supplier_id' => $supplier->id, 'inventory_item_id' => $item->id]);

    expect(fn () => $this->links->create(['supplier_id' => $supplier->id, 'inventory_item_id' => $item->id, 'price' => '10']))
        ->toThrow(ValidationException::class, 'Este proveedor ya tiene un precio para este insumo.');
    expect(SupplierItem::query()->count())->toBe(1);
});

test('volver a vincular un par quitado lo reactiva con el mismo id y nuevos datos', function () {
    $supplier = $this->suppliers->create(supplierData());
    $item = makeInventoryItem();
    $link = $this->links->create(['supplier_id' => $supplier->id, 'inventory_item_id' => $item->id, 'price' => '10']);
    $this->links->deactivate($link);

    expect($this->links->list()->total())->toBe(0);

    $revived = $this->links->create(['supplier_id' => $supplier->id, 'inventory_item_id' => $item->id, 'supplier_sku' => 'NEW', 'price' => '12.00']);

    expect($revived->id)->toBe($link->id)
        ->and($revived->is_active)->toBeTrue()
        ->and($revived->supplier_sku)->toBe('NEW')
        ->and((string) $revived->price)->toBe('12.00')
        ->and(SupplierItem::query()->count())->toBe(1);
});

test('el precio no puede ser negativo ni tener más de 2 decimales; editar solo cambia código y precio', function () {
    $supplier = $this->suppliers->create(supplierData());
    $item = makeInventoryItem();

    expect(fn () => $this->links->create(['supplier_id' => $supplier->id, 'inventory_item_id' => $item->id, 'price' => '-1']))
        ->toThrow(ValidationException::class, 'El precio no puede ser negativo.');
    expect(fn () => $this->links->create(['supplier_id' => $supplier->id, 'inventory_item_id' => $item->id, 'price' => '1.234']))
        ->toThrow(ValidationException::class, 'El precio admite hasta 2 decimales.');

    $link = $this->links->create(['supplier_id' => $supplier->id, 'inventory_item_id' => $item->id, 'price' => '5']);
    $other = makeInventoryItem('Mascarillas');
    $this->links->update($link, ['supplier_sku' => 'X-1', 'price' => '', 'inventory_item_id' => $other->id]);
    $link->refresh();

    expect($link->supplier_sku)->toBe('X-1')
        ->and($link->price)->toBeNull()
        ->and($link->inventory_item_id)->toBe($item->id);
});

test('proveedor e insumo deben ser de la misma clínica', function () {
    $supplier = $this->suppliers->create(supplierData());
    $item = makeInventoryItem();
    $other = Clinic::query()->create(['trade_name' => 'Otra clínica']);
    $foreignItem = makeInventoryItem('Ajeno', $other->id);
    $foreignContact = new Contact(['name' => 'Proveedor ajeno', 'contact_type' => 'supplier']);
    $foreignContact->clinic_id = $other->id;
    $foreignContact->save();
    $foreignSupplier = new Supplier(['id' => $foreignContact->id]);
    $foreignSupplier->clinic_id = $other->id;
    $foreignSupplier->save();

    expect(fn () => $this->links->create(['supplier_id' => $foreignSupplier->id, 'inventory_item_id' => $item->id]))
        ->toThrow(ValidationException::class, 'El proveedor no existe en esta clínica.');
    expect(fn () => $this->links->create(['supplier_id' => $supplier->id, 'inventory_item_id' => $foreignItem->id]))
        ->toThrow(ValidationException::class, 'El insumo no existe en esta clínica.');
    expect(SupplierItem::query()->withoutGlobalScopes()->count())->toBe(0);
});

test('un contacto «Proveedor» sin ficha de compra no se puede vincular', function () {
    $contact = app(ContactService::class)->create(['name' => 'Solo contacto', 'contact_type' => ContactType::Supplier->value]);
    $item = makeInventoryItem();

    expect(fn () => $this->links->create(['supplier_id' => $contact->id, 'inventory_item_id' => $item->id]))
        ->toThrow(ValidationException::class, 'El proveedor no existe en esta clínica.');
});

test('el listado de precios filtra por proveedor y por insumo y ordena por proveedor e insumo', function () {
    $alfa = $this->suppliers->create(supplierData(['name' => 'Alfa Dental']));
    $zeta = $this->suppliers->create(supplierData(['name' => 'Zeta Insumos']));
    $guantes = makeInventoryItem('Guantes');
    $algodon = makeInventoryItem('Algodón');

    $this->links->create(['supplier_id' => $zeta->id, 'inventory_item_id' => $guantes->id, 'price' => '20']);
    $this->links->create(['supplier_id' => $alfa->id, 'inventory_item_id' => $guantes->id, 'price' => '22']);
    $this->links->create(['supplier_id' => $alfa->id, 'inventory_item_id' => $algodon->id, 'price' => '5']);

    $rows = $this->links->list()->getCollection()->map(fn ($l) => $l->supplier->contact->name.'/'.$l->inventoryItem->name)->all();

    expect($rows)->toBe(['Alfa Dental/Algodón', 'Alfa Dental/Guantes', 'Zeta Insumos/Guantes'])
        ->and($this->links->list(supplierId: $alfa->id)->total())->toBe(2)
        ->and($this->links->list(inventoryItemId: $guantes->id)->total())->toBe(2)
        ->and($this->links->list($zeta->id, $algodon->id)->total())->toBe(0);
});

// --- Permisos y pantallas ------------------------------------------------

test('reparto por rol: odontólogo solo consulta; recepción y asistente gestionan', function () {
    $dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $receptionist = User::factory()->create()->assignRole(UserRole::Receptionist->value);
    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);

    expect($dentist->can('suppliers.view'))->toBeTrue()
        ->and($dentist->can('supplier_items.view'))->toBeTrue()
        ->and($dentist->can('suppliers.manage'))->toBeFalse()
        ->and($dentist->can('supplier_items.manage'))->toBeFalse()
        ->and($receptionist->can('suppliers.manage'))->toBeTrue()
        ->and($receptionist->can('supplier_items.manage'))->toBeTrue()
        ->and($assistant->can('suppliers.manage'))->toBeTrue()
        ->and($assistant->can('supplier_items.manage'))->toBeTrue();
});

test('el odontólogo ve las pantallas pero no puede crear', function () {
    $dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->actingAs($dentist);

    $this->get(route('suppliers.index'))->assertOk()->assertDontSee('data-testid="nuevo-proveedor"', false);
    $this->get(route('suppliers.items'))->assertOk()->assertDontSee('data-testid="nuevo-vinculo"', false);

    Volt::test('pages.suppliers.index')->call('openCreate')->assertForbidden();
    Volt::test('pages.suppliers.items')->call('openCreate')->assertForbidden();
});

test('un usuario sin permiso no entra a proveedores', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $this->get(route('suppliers.index'))->assertForbidden();
    $this->get(route('suppliers.items'))->assertForbidden();
});

test('la pantalla de proveedores crea, edita, filtra y desactiva', function () {
    Volt::test('pages.suppliers.index')
        ->call('openCreate')
        ->set('form.name', 'Distribuidora Dental Lima')
        ->set('form.phone', '987654321')
        ->set('form.payment_terms', 'Contado')
        ->set('form.lead_time_days', '2')
        ->set('form.is_preferred', true)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Distribuidora Dental Lima')
        ->assertSee('Contado')
        ->assertSee('Preferido');

    $supplier = $this->suppliers->list()->getCollection()->first();

    Volt::test('pages.suppliers.index')
        ->call('startEdit', $supplier->id)
        ->assertSet('form.payment_terms', 'Contado')
        ->set('form.lead_time_days', '-5')
        ->call('save')
        ->assertHasErrors(['form.lead_time_days']);

    Volt::test('pages.suppliers.index')
        ->set('search', 'otro nombre')
        ->assertSee('No hay proveedores con estos filtros')
        ->set('search', '')
        ->call('toggleActive', $supplier->id)
        ->assertSee('No hay proveedores con estos filtros')
        ->set('includeInactive', true)
        ->assertSee('Distribuidora Dental Lima')
        ->assertSee('Inactivo');
});

test('la pantalla de precios vincula, edita y quita', function () {
    $supplier = $this->suppliers->create(supplierData());
    $item = makeInventoryItem();

    Volt::test('pages.suppliers.items')
        ->call('openCreate')
        ->set('form.supplier_id', (string) $supplier->id)
        ->set('form.inventory_item_id', (string) $item->id)
        ->set('form.supplier_sku', 'GN-100')
        ->set('form.price', '1250.5')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('GN-100')
        ->assertSee('S/ 1,250.50');

    $link = SupplierItem::query()->firstOrFail();

    Volt::test('pages.suppliers.items', [])
        ->set('supplierFilter', (string) $supplier->id)
        ->call('startEdit', $link->id)
        ->set('form.price', '-3')
        ->call('save')
        ->assertHasErrors(['form.price'])
        ->set('form.price', '30')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('S/ 30.00')
        ->call('remove', $link->id)
        ->assertSee('No hay precios con estos filtros');

    expect($link->refresh()->is_active)->toBeFalse();
});

test('el seed completo registra los permisos y el menú enlaza Proveedores', function () {
    $this->seed(DatabaseSeeder::class);
    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);
    $noPerm = User::factory()->create();

    expect($assistant->can('suppliers.manage'))->toBeTrue();

    $this->actingAs($assistant)->get(route('dashboard'))->assertOk()
        ->assertSee('href="'.route('suppliers.index').'"', false);
    $this->actingAs($noPerm)->get(route('dashboard'))->assertOk()
        ->assertDontSee('href="'.route('suppliers.index').'"', false);
});

test('si guardar la ficha falla dentro de la transacción, el contacto se revierte', function () {
    Supplier::creating(function () {
        throw new RuntimeException('fallo simulado');
    });

    expect(fn () => $this->suppliers->create(supplierData()))->toThrow(RuntimeException::class, 'fallo simulado');
    expect(Contact::query()->count())->toBe(0)
        ->and(Supplier::query()->count())->toBe(0);
});

test('la pantalla de precios muestra el proveedor e insumo inactivos que se filtran o editan', function () {
    $supplier = $this->suppliers->create(supplierData(['name' => 'Proveedor Dormido']));
    $item = makeInventoryItem('Insumo Retirado');
    $link = $this->links->create(['supplier_id' => $supplier->id, 'inventory_item_id' => $item->id, 'price' => '8']);
    $this->suppliers->setActive($supplier, false);
    $item->update(['is_active' => false]);

    Volt::test('pages.suppliers.items')
        ->assertDontSee('Proveedor Dormido (inactivo)')
        ->set('supplierFilter', (string) $supplier->id)
        ->assertSee('Proveedor Dormido (inactivo)')
        ->call('startEdit', $link->id)
        ->assertSee('Insumo Retirado (cajas) · inactivo')
        ->set('form.price', '9')
        ->call('save')
        ->assertHasNoErrors();

    expect((string) $link->refresh()->price)->toBe('9.00');
});

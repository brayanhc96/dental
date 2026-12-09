<?php

use App\Enums\ContactType;
use App\Models\InventoryItem;
use App\Models\Supplier;
use App\Services\SupplierItemService;
use App\Support\MoneyFormatter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    #[Url(as: 'proveedor', history: true)]
    public string $supplierFilter = '';

    #[Url(as: 'insumo', history: true)]
    public string $itemFilter = '';

    /** @var array<string, string> */
    public array $form = [];

    public ?int $editingId = null;

    public bool $showForm = false;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('supplier_items.view'), 403);
        $this->resetForm();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['supplierFilter', 'itemFilter'], true)) {
            $this->resetPage();
        }
    }

    private function authorizeManage(): void
    {
        abort_unless(auth()->user()?->can('supplier_items.manage'), 403);
    }

    private function resetForm(): void
    {
        $this->form = [
            'supplier_id' => ctype_digit($this->supplierFilter) ? $this->supplierFilter : '',
            'inventory_item_id' => ctype_digit($this->itemFilter) ? $this->itemFilter : '',
            'supplier_sku' => '',
            'price' => '',
        ];
    }

    public function openCreate(): void
    {
        $this->authorizeManage();
        $this->editingId = null;
        $this->resetForm();
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function startEdit(int $id, SupplierItemService $links): void
    {
        $this->authorizeManage();
        $link = $links->find($id);

        $this->editingId = $link->id;
        $this->form = [
            'supplier_id' => (string) $link->supplier_id,
            'inventory_item_id' => (string) $link->inventory_item_id,
            'supplier_sku' => (string) $link->supplier_sku,
            'price' => $link->price === null ? '' : (string) $link->price,
        ];
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function cancelForm(): void
    {
        $this->showForm = false;
        $this->editingId = null;
        $this->resetErrorBag();
        $this->resetForm();
    }

    public function save(SupplierItemService $links): void
    {
        $this->authorizeManage();
        $this->resetErrorBag();

        try {
            if ($this->editingId !== null) {
                $links->update($links->find($this->editingId), $this->form);
            } else {
                $links->create($this->form);
            }
        } catch (ValidationException $e) {
            $this->setErrorBag(collect($e->errors())->mapWithKeys(fn (array $m, string $k) => ['form.'.$k => $m])->all());

            return;
        }

        $message = $this->editingId !== null ? 'Precio actualizado.' : 'Insumo vinculado al proveedor.';
        $this->cancelForm();
        session()->flash('status', $message);
    }

    public function remove(int $id, SupplierItemService $links): void
    {
        $this->authorizeManage();
        $links->deactivate($links->find($id));
        if ($this->editingId === $id) {
            $this->cancelForm();
        }
        session()->flash('status', 'Vínculo quitado. Se conserva en el historial.');
    }

    public function with(SupplierItemService $links): array
    {
        $supplierId = ctype_digit($this->supplierFilter) ? (int) $this->supplierFilter : null;
        $itemId = ctype_digit($this->itemFilter) ? (int) $this->itemFilter : null;

        // Opciones: proveedores activos (con ficha) e insumos activos, por nombre. Se suman el proveedor y el
        // insumo filtrados o en edición aunque estén inactivos, para que el select muestre lo seleccionado.
        $keepSuppliers = array_values(array_filter([$supplierId, ctype_digit((string) ($this->form['supplier_id'] ?? '')) ? (int) $this->form['supplier_id'] : null]));
        $keepItems = array_values(array_filter([$itemId, ctype_digit((string) ($this->form['inventory_item_id'] ?? '')) ? (int) $this->form['inventory_item_id'] : null]));

        $supplierOptions = Supplier::query()
            ->with('contact')
            ->whereHas('contact', fn ($q) => $q->where('contacts.contact_type', ContactType::Supplier->value))
            ->where(fn ($q) => $q->whereHas('contact', fn ($c) => $c->where('contacts.is_active', true))->orWhereIn('suppliers.id', $keepSuppliers))
            ->get()
            ->sortBy(fn (Supplier $s) => mb_strtolower($s->contact->name))
            ->values();

        $itemOptions = InventoryItem::query()
            ->where(fn ($q) => $q->where('inventory_items.is_active', true)->orWhereIn('inventory_items.id', $keepItems))
            ->orderBy('name')
            ->get(['id', 'name', 'unit', 'is_active']);

        return [
            'links' => $links->list($supplierId, $itemId),
            'supplierOptions' => $supplierOptions,
            'itemOptions' => $itemOptions,
            'canManage' => (bool) auth()->user()?->can('supplier_items.manage'),
            'hasFilters' => $supplierId !== null || $itemId !== null,
            'money' => fn ($value) => MoneyFormatter::format($value),
        ];
    }
}; ?>

<div>
    <x-page-header title="Precios por insumo" subtitle="Qué proveedor vende cada insumo del inventario, con su código y precio unitario." :back="auth()->user()?->can('suppliers.view') ? route('suppliers.index') : null">
        <x-slot:actions>
            @if ($canManage)
                <button type="button" class="btn-primary" wire:click="openCreate" data-testid="nuevo-vinculo">Vincular insumo</button>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if (session('status'))
        <p class="mb-4 rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif

    @if ($canManage && $showForm)
        <form wire:submit="save" class="card mb-4 grid gap-3 p-4 sm:grid-cols-2 nav:grid-cols-4" aria-label="{{ $editingId !== null ? 'Editar precio' : 'Vincular insumo' }}" novalidate>
            <div class="flex flex-wrap items-center justify-between gap-2 sm:col-span-2 nav:col-span-4">
                <p class="text-sm font-semibold text-ink">{{ $editingId !== null ? 'Editar precio' : 'Vincular insumo a un proveedor' }}</p>
                <button type="button" class="btn-ghost text-sm" wire:click="cancelForm">Cancelar</button>
            </div>
            <x-select name="form.supplier_id" label="Proveedor" wire:model="form.supplier_id" :disabled="$editingId !== null">
                @foreach ($supplierOptions as $option)
                    <option value="{{ $option->id }}">{{ $option->contact->name }}{{ $option->contact->is_active ? '' : ' (inactivo)' }}</option>
                @endforeach
            </x-select>
            <x-select name="form.inventory_item_id" label="Insumo" wire:model="form.inventory_item_id" :disabled="$editingId !== null">
                @foreach ($itemOptions as $option)
                    <option value="{{ $option->id }}">{{ $option->name }} ({{ $option->unit }}){{ $option->is_active ? '' : ' · inactivo' }}</option>
                @endforeach
            </x-select>
            <x-input name="form.supplier_sku" label="Código del proveedor" hint="Opcional." wire:model="form.supplier_sku" />
            <x-input name="form.price" label="Precio unitario (S/)" type="number" min="0" step="0.01" inputmode="decimal" hint="Opcional." wire:model="form.price" />
            <div class="flex flex-col justify-end sm:col-span-2 nav:col-span-4 nav:items-end">
                <button type="submit" class="btn-primary w-full nav:w-auto" data-testid="guardar-vinculo">{{ $editingId !== null ? 'Guardar cambios' : 'Vincular' }}</button>
            </div>
        </form>
    @endif

    <form class="card mb-4 grid gap-3 p-4 sm:grid-cols-2 nav:grid-cols-4 nav:items-end" role="search" aria-label="Filtrar precios por insumo" novalidate>
        <x-select name="supplierFilter" label="Proveedor" wire:model.live="supplierFilter" :placeholder="null">
            <option value="">Todos los proveedores</option>
            @foreach ($supplierOptions as $option)
                <option value="{{ $option->id }}">{{ $option->contact->name }}{{ $option->contact->is_active ? '' : ' (inactivo)' }}</option>
            @endforeach
        </x-select>
        <x-select name="itemFilter" label="Insumo" wire:model.live="itemFilter" :placeholder="null">
            <option value="">Todos los insumos</option>
            @foreach ($itemOptions as $option)
                <option value="{{ $option->id }}">{{ $option->name }}{{ $option->is_active ? '' : ' (inactivo)' }}</option>
            @endforeach
        </x-select>
        <div class="flex items-center pb-1">
            @if ($hasFilters)
                <button type="button" class="btn-ghost text-sm" wire:click="$set('supplierFilter', ''); $set('itemFilter', '')">Limpiar filtros</button>
            @endif
        </div>
    </form>

    @if ($links->isEmpty())
        <div class="card mb-4">
            <x-empty-state icon="ph-tag" title="No hay precios con estos filtros">
                @if ($canManage)
                    Vincula un insumo del inventario con «Vincular insumo».
                @else
                    Prueba con otros filtros.
                @endif
            </x-empty-state>
        </div>
    @else
        <div class="card mb-4 overflow-x-auto">
            <table class="w-full min-w-[720px] text-left text-sm">
                <caption class="sr-only">Precios de insumos por proveedor</caption>
                <thead class="border-b border-line text-xs uppercase tracking-wide text-mute">
                    <tr>
                        <th scope="col" class="px-4 py-3 font-medium">Proveedor</th>
                        <th scope="col" class="px-4 py-3 font-medium">Insumo</th>
                        <th scope="col" class="px-4 py-3 font-medium">Código del proveedor</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium">Precio unitario</th>
                        <th scope="col" class="px-4 py-3"><span class="sr-only">Acciones</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($links as $link)
                        <tr class="border-t border-line" wire:key="link-{{ $link->id }}">
                            <td class="px-4 py-3">
                                <span class="font-medium text-ink">{{ $link->supplier->contact->name }}</span>
                                @if ($link->supplier->is_preferred)
                                    <span class="ml-1 inline-flex items-center rounded-full bg-accent-50 px-2 py-0.5 text-xs font-semibold text-accent">Preferido</span>
                                @endif
                                @if (! $link->supplier->contact->is_active)
                                    <span class="ml-1 inline-flex items-center rounded-full bg-line px-2 py-0.5 text-xs font-semibold text-ink-2">Inactivo</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">{{ $link->inventoryItem->name }} <span class="text-xs text-mute">({{ $link->inventoryItem->unit }})</span></td>
                            <td class="px-4 py-3 tabular-nums">{{ $link->supplier_sku ?? '—' }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $link->price !== null ? $money($link->price) : '—' }}</td>
                            <td class="px-4 py-3 text-right">
                                @if ($canManage)
                                    <div class="flex flex-wrap justify-end gap-1">
                                        <button type="button" class="btn-ghost text-sm" wire:click="startEdit({{ $link->id }})">Editar</button>
                                        <button type="button" class="btn-ghost text-sm" wire:click="remove({{ $link->id }})" wire:confirm="¿Quitar «{{ $link->inventoryItem->name }}» de {{ $link->supplier->contact->name }}? Se conserva en el historial.">Quitar</button>
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mb-4">{{ $links->links() }}</div>
    @endif
</div>

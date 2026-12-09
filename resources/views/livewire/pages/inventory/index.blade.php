<?php

use App\Enums\InventoryCategory;
use App\Enums\StockMovementReason;
use App\Models\InventoryItem;
use App\Models\StockMovement;
use App\Services\InventoryService;
use App\Support\MoneyFormatter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    #[Url(as: 'categoria', history: true)]
    public string $category = '';

    #[Url(as: 'bajo', history: true)]
    public bool $lowStockOnly = false;

    #[Url(as: 'inactivos', history: true)]
    public bool $includeInactive = false;

    #[Url(as: 'buscar', history: true)]
    public string $search = '';

    /** @var array<string, string> */
    public array $form = [];

    /** Artículo que se edita con el formulario (null = alta nueva). */
    public ?int $editingId = null;

    public bool $showForm = false;

    /** Artículo con el panel «Ajustar stock» abierto. */
    public ?int $adjustingId = null;

    /** @var array<string, string> */
    public array $adjust = ['delta' => '', 'reason' => 'adjustment', 'note' => ''];

    /** Artículo cuyo historial de movimientos se muestra. */
    public ?int $movementsItemId = null;

    public string $movementReason = '';

    public ?int $deletingId = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('inventory.view'), 403);
        $this->resetForm();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['category', 'lowStockOnly', 'includeInactive', 'search'], true)) {
            $this->resetPage();
        }

        if ($property === 'movementReason') {
            $this->resetPage('movimientos');
        }
    }

    private function authorizeManage(): void
    {
        abort_unless(auth()->user()?->can('inventory.manage'), 403);
    }

    private function resetForm(): void
    {
        $this->form = [
            'name' => '',
            'category' => InventoryCategory::Consumables->value,
            'unit' => 'unidades',
            'stock_quantity' => '0',
            'min_quantity' => '0',
            'unit_cost' => '',
            'notes' => '',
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

    public function startEdit(int $id): void
    {
        $this->authorizeManage();
        $item = InventoryItem::query()->findOrFail($id);

        $this->editingId = $item->id;
        $this->form = [
            'name' => $item->name,
            'category' => $item->category->value,
            'unit' => $item->unit,
            'stock_quantity' => (string) $item->stock_quantity,
            'min_quantity' => (string) $item->min_quantity,
            'unit_cost' => $item->unit_cost !== null ? (string) $item->unit_cost : '',
            'notes' => (string) $item->notes,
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

    public function save(InventoryService $inventory): void
    {
        $this->authorizeManage();
        $this->resetErrorBag();

        try {
            if ($this->editingId !== null) {
                $inventory->update(InventoryItem::query()->findOrFail($this->editingId), $this->form);
            } else {
                $inventory->create($this->form);
            }
        } catch (ValidationException $e) {
            $this->setErrorBag(collect($e->errors())->mapWithKeys(fn (array $m, string $k) => ['form.'.$k => $m])->all());

            return;
        }

        $message = $this->editingId !== null ? 'Artículo actualizado.' : 'Artículo añadido al inventario.';
        $this->cancelForm();
        session()->flash('status', $message);
    }

    /** Botones rápidos −1 / +1: salida por consumo o entrada por reposición. */
    public function step(int $id, int $direction, InventoryService $inventory): void
    {
        $this->authorizeManage();
        $item = InventoryItem::query()->active()->findOrFail($id);

        try {
            $inventory->adjust(
                $item,
                $direction > 0 ? '1' : '-1',
                $direction > 0 ? StockMovementReason::Restock->value : StockMovementReason::Consumption->value,
            );
        } catch (ValidationException $e) {
            session()->flash('error', collect($e->errors())->flatten()->first());
        }
    }

    public function openAdjust(int $id): void
    {
        $this->authorizeManage();
        InventoryItem::query()->active()->findOrFail($id);
        $this->adjustingId = $id;
        $this->adjust = ['delta' => '', 'reason' => StockMovementReason::Adjustment->value, 'note' => ''];
        $this->resetErrorBag();
    }

    public function cancelAdjust(): void
    {
        $this->adjustingId = null;
        $this->resetErrorBag();
    }

    public function applyAdjust(InventoryService $inventory): void
    {
        $this->authorizeManage();
        $this->resetErrorBag();
        $item = InventoryItem::query()->active()->findOrFail($this->adjustingId);

        try {
            $inventory->adjust($item, (string) $this->adjust['delta'], (string) $this->adjust['reason'], $this->adjust['note'] ?? null);
        } catch (ValidationException $e) {
            $this->setErrorBag(collect($e->errors())->mapWithKeys(fn (array $m, string $k) => ['adjust.'.$k => $m])->all());

            return;
        }

        $this->adjustingId = null;
        session()->flash('status', 'Stock ajustado.');
    }

    public function toggleActive(int $id, InventoryService $inventory): void
    {
        $this->authorizeManage();
        $item = InventoryItem::query()->findOrFail($id);
        $inventory->setActive($item, ! $item->is_active);
        session()->flash('status', $item->is_active ? 'Artículo reactivado.' : 'Artículo desactivado.');
    }

    public function confirmDelete(int $id): void
    {
        $this->authorizeManage();
        $this->deletingId = InventoryItem::query()->findOrFail($id)->id;
    }

    public function cancelDelete(): void
    {
        $this->deletingId = null;
    }

    public function delete(InventoryService $inventory): void
    {
        $this->authorizeManage();
        $item = InventoryItem::query()->findOrFail($this->deletingId);
        $this->deletingId = null;

        try {
            $inventory->delete($item);
        } catch (ValidationException $e) {
            session()->flash('error', collect($e->errors())->flatten()->first());

            return;
        }

        session()->flash('status', 'Artículo eliminado.');
    }

    public function showMovements(int $id): void
    {
        $this->movementsItemId = InventoryItem::query()->findOrFail($id)->id;
        $this->movementReason = '';
        $this->resetPage('movimientos');
    }

    public function closeMovements(): void
    {
        $this->movementsItemId = null;
    }

    public function with(InventoryService $inventory): array
    {
        $canManage = (bool) auth()->user()?->can('inventory.manage');
        $includeInactive = $canManage && $this->includeInactive;
        $category = InventoryCategory::tryFrom($this->category);
        $search = trim($this->search);

        $items = InventoryItem::query()
            ->when(! $includeInactive, fn ($q) => $q->active())
            ->when($category !== null, fn ($q) => $q->where('category', $category->value))
            ->when($this->lowStockOnly, fn ($q) => $q->lowStock())
            ->when($search !== '', fn ($q) => $q->where('name', 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->orderBy('name')
            ->paginate(20);

        $lowItems = InventoryItem::query()->active()->lowStock()->orderBy('name')->get(['id', 'name', 'stock_quantity', 'min_quantity', 'unit']);

        $movementsItem = $this->movementsItemId !== null ? InventoryItem::query()->find($this->movementsItemId) : null;
        $reasonFilter = StockMovementReason::tryFrom($this->movementReason);
        $movements = $movementsItem === null ? null : StockMovement::query()
            ->where('inventory_item_id', $movementsItem->id)
            ->when($reasonFilter !== null, fn ($q) => $q->where('reason', $reasonFilter->value))
            ->with('actor:id,name')
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(50, pageName: 'movimientos');

        $valuation = $inventory->valuation();

        return [
            'items' => $items,
            'lowItems' => $lowItems,
            'categories' => InventoryCategory::cases(),
            'manualReasons' => StockMovementReason::manual(),
            'reasons' => StockMovementReason::cases(),
            'canManage' => $canManage,
            'canSeeConsumables' => (bool) auth()->user()?->can('treatment_consumables.view'),
            'valuationTotal' => MoneyFormatter::format($valuation['total']),
            'valuation' => $valuation,
            'movementsItem' => $movementsItem,
            'movements' => $movements,
            'adjustingItem' => $this->adjustingId !== null ? InventoryItem::query()->find($this->adjustingId) : null,
            'deletingItem' => $this->deletingId !== null ? InventoryItem::query()->find($this->deletingId) : null,
            'hasFilters' => $this->category !== '' || $this->lowStockOnly || $this->includeInactive || $search !== '',
        ];
    }
}; ?>

@php
    $qty = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, '.', ','), '0'), '.');
@endphp

<div>
    <x-page-header title="Inventario" subtitle="Insumos y materiales del consultorio: stock, mínimos, movimientos y alertas de stock bajo.">
        <x-slot:actions>
            @if ($canSeeConsumables)
                <a href="{{ route('inventory.consumables') }}" wire:navigate class="btn-outline">Insumos por tratamiento</a>
            @endif
            @if ($canManage)
                <button type="button" class="btn-primary" wire:click="openCreate" data-testid="nuevo-articulo">Añadir artículo</button>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if (session('status'))
        <p class="mb-4 rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif
    @if (session('error'))
        <p class="mb-4 rounded-lg border border-danger bg-danger-50 px-4 py-3 text-sm text-danger" role="alert" data-testid="error-inventario">{{ session('error') }}</p>
    @endif

    <div class="mb-4 grid gap-4 nav:grid-cols-[1fr_2fr]">
        <section class="card p-4" aria-labelledby="valor-stock-titulo">
            <h2 id="valor-stock-titulo" class="text-sm font-semibold text-ink">Valor del stock</h2>
            <p class="mt-1 text-2xl font-bold tabular-nums text-ink" data-testid="valor-stock">{{ $valuationTotal }}</p>
            <p class="mt-1 text-xs text-mute">
                {{ $valuation['valued'] }} {{ $valuation['valued'] === 1 ? 'artículo activo con costo' : 'artículos activos con costo' }}@if ($valuation['unvalued'] > 0) · {{ $valuation['unvalued'] }} sin costo unitario (no suman)@endif
            </p>
        </section>

        <section @class(['card p-4', 'border-danger' => $lowItems->isNotEmpty()]) aria-labelledby="stock-bajo-titulo" data-testid="alerta-stock-bajo">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="stock-bajo-titulo" class="text-sm font-semibold text-ink">
                    <i class="ph ph-warning {{ $lowItems->isNotEmpty() ? 'text-danger' : 'text-mute' }}" aria-hidden="true"></i>
                    Stock bajo
                </h2>
                @if ($lowItems->isNotEmpty() && ! $lowStockOnly)
                    <button type="button" class="btn-ghost text-sm" wire:click="$set('lowStockOnly', true)">Ver solo stock bajo</button>
                @endif
            </div>
            @if ($lowItems->isEmpty())
                <p class="mt-2 text-sm text-mute">Todos los artículos activos están por encima de su mínimo.</p>
            @else
                <p class="mt-1 text-sm text-danger">{{ $lowItems->count() }} {{ $lowItems->count() === 1 ? 'artículo llegó' : 'artículos llegaron' }} a su stock mínimo.</p>
                <ul class="mt-2 flex flex-wrap gap-2">
                    @foreach ($lowItems->take(12) as $low)
                        <li class="rounded-full border border-line px-3 py-1 text-xs text-ink-2">{{ $low->name }}: <span class="font-semibold tabular-nums text-danger">{{ $qty($low->stock_quantity) }}</span> / {{ $qty($low->min_quantity) }} {{ $low->unit }}</li>
                    @endforeach
                    @if ($lowItems->count() > 12)
                        <li class="px-1 py-1 text-xs text-mute">y {{ $lowItems->count() - 12 }} más</li>
                    @endif
                </ul>
            @endif
        </section>
    </div>

    @if ($canManage && $showForm)
        <form wire:submit="save" class="card mb-4 grid gap-3 p-4 sm:grid-cols-2 nav:grid-cols-4" aria-label="{{ $editingId !== null ? 'Editar artículo' : 'Añadir artículo' }}" novalidate>
            <div class="flex flex-wrap items-center justify-between gap-2 sm:col-span-2 nav:col-span-4">
                <p class="text-sm font-semibold text-ink">{{ $editingId !== null ? 'Editar artículo' : 'Añadir artículo' }}</p>
                <button type="button" class="btn-ghost text-sm" wire:click="cancelForm">Cancelar</button>
            </div>
            <div class="sm:col-span-2">
                <x-input name="form.name" label="Artículo" wire:model="form.name" />
            </div>
            <x-select name="form.category" label="Categoría" wire:model="form.category" :placeholder="null">
                @foreach ($categories as $option)
                    <option value="{{ $option->value }}">{{ $option->label() }}</option>
                @endforeach
            </x-select>
            <x-input name="form.unit" label="Unidad" hint="Ej.: unidades, cajas, ml." wire:model="form.unit" />
            <x-input name="form.stock_quantity" label="Stock" inputmode="decimal" :hint="$editingId !== null ? 'Si lo cambias queda como «Corrección» en el historial.' : 'Stock de apertura.'" wire:model="form.stock_quantity" />
            <x-input name="form.min_quantity" label="Mínimo" inputmode="decimal" hint="Con stock igual o menor se avisa «Stock bajo»." wire:model="form.min_quantity" />
            <x-money name="form.unit_cost" label="Costo unitario" hint="Opcional. Se usa para el valor del stock." wire:model="form.unit_cost" />
            <div class="sm:col-span-2 nav:col-span-3">
                <x-textarea name="form.notes" label="Notas" rows="2" hint="Opcional." wire:model="form.notes" />
            </div>
            <div class="flex flex-col justify-end">
                <button type="submit" class="btn-primary w-full" data-testid="guardar-articulo">{{ $editingId !== null ? 'Guardar cambios' : 'Añadir artículo' }}</button>
            </div>
        </form>
    @endif

    @if ($canManage && $adjustingItem)
        <form wire:submit="applyAdjust" class="card mb-4 grid gap-3 p-4 sm:grid-cols-2 nav:grid-cols-[1fr_1fr_2fr_auto_auto] nav:items-end" aria-label="Ajustar stock" novalidate>
            <p class="text-sm font-semibold text-ink sm:col-span-2 nav:col-span-5">
                Ajustar stock de {{ $adjustingItem->name }}
                <span class="font-normal text-mute">(actual: {{ $qty($adjustingItem->stock_quantity) }} {{ $adjustingItem->unit }})</span>
            </p>
            <x-select name="adjust.reason" label="Motivo" wire:model="adjust.reason" :placeholder="null">
                @foreach ($manualReasons as $option)
                    <option value="{{ $option->value }}">{{ $option->label() }}</option>
                @endforeach
            </x-select>
            <x-input name="adjust.delta" label="Ajustar en…" inputmode="decimal" hint="Positivo suma, negativo resta (ej.: 10 o -2)." wire:model="adjust.delta" />
            <x-input name="adjust.note" label="Nota" hint="Opcional." wire:model="adjust.note" />
            <button type="submit" class="btn-primary" data-testid="aplicar-ajuste">Aplicar</button>
            <button type="button" class="btn-outline" wire:click="cancelAdjust">Cancelar</button>
        </form>
    @endif

    @if ($canManage && $deletingItem)
        <div class="card mb-4 flex flex-wrap items-center justify-between gap-3 p-4" role="alertdialog" aria-labelledby="eliminar-titulo">
            <p id="eliminar-titulo" class="text-sm text-ink">¿Eliminar «{{ $deletingItem->name }}» del inventario? No se puede deshacer.</p>
            <div class="flex gap-2">
                <button type="button" class="btn-danger" wire:click="delete">Eliminar</button>
                <button type="button" class="btn-outline" wire:click="cancelDelete">Cancelar</button>
            </div>
        </div>
    @endif

    <form class="card mb-4 grid gap-3 p-4 sm:grid-cols-2 nav:grid-cols-4 nav:items-end" role="search" aria-label="Filtrar inventario" novalidate>
        <x-input name="search" label="Buscar" placeholder="Nombre del artículo" wire:model.live.debounce.300ms="search" />
        <x-select name="category" label="Categoría" wire:model.live="category" :placeholder="null">
            <option value="">Todas las categorías</option>
            @foreach ($categories as $option)
                <option value="{{ $option->value }}">{{ $option->label() }}</option>
            @endforeach
        </x-select>
        <label class="flex items-center gap-2 pb-2 text-sm text-ink">
            <input type="checkbox" wire:model.live="lowStockOnly" class="size-4 rounded-[4px] border-line-field text-accent focus:ring-accent">
            Solo stock bajo
        </label>
        <div class="flex flex-wrap items-center justify-between gap-2 pb-1">
            @if ($canManage)
                <label class="flex items-center gap-2 text-sm text-ink">
                    <input type="checkbox" wire:model.live="includeInactive" class="size-4 rounded-[4px] border-line-field text-accent focus:ring-accent">
                    Mostrar inactivos
                </label>
            @endif
            @if ($hasFilters)
                <button type="button" class="btn-ghost text-sm" wire:click="$set('category', ''); $set('lowStockOnly', false); $set('includeInactive', false); $set('search', '')">Limpiar filtros</button>
            @endif
        </div>
    </form>

    @if ($items->isEmpty())
        <div class="card mb-4">
            <x-empty-state icon="ph-package" title="No hay artículos con estos filtros">
                @if ($canManage)
                    Añade el primer artículo con «Añadir artículo» o cambia los filtros.
                @else
                    Prueba con otros filtros.
                @endif
            </x-empty-state>
        </div>
    @else
        <div class="card mb-4 overflow-x-auto">
            <table class="w-full min-w-[860px] text-left text-sm">
                <caption class="sr-only">Artículos del inventario</caption>
                <thead class="border-b border-line text-xs uppercase tracking-wide text-mute">
                    <tr>
                        <th scope="col" class="px-4 py-3 font-medium">Artículo</th>
                        <th scope="col" class="px-4 py-3 font-medium">Categoría</th>
                        <th scope="col" class="px-4 py-3 font-medium">Stock</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium">Mínimo</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium">Costo unitario</th>
                        <th scope="col" class="px-4 py-3 font-medium">Estado</th>
                        <th scope="col" class="px-4 py-3"><span class="sr-only">Acciones</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($items as $item)
                        @php($low = $item->isLowStock())
                        <tr class="border-t border-line" wire:key="item-{{ $item->id }}">
                            <td class="px-4 py-3">
                                <span class="font-medium text-ink">{{ $item->name }}</span>
                                @if ($item->notes)
                                    <p class="max-w-xs truncate text-xs text-mute" title="{{ $item->notes }}">{{ $item->notes }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3">{{ $item->category->label() }}</td>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-1">
                                    @if ($canManage && $item->is_active)
                                        <button type="button" class="btn-ghost size-8 p-0" wire:click="step({{ $item->id }}, -1)" aria-label="Reducir stock de {{ $item->name }}" title="Reducir stock (consumo)"><i class="ph ph-minus" aria-hidden="true"></i></button>
                                    @endif
                                    <span class="min-w-[3.5rem] text-center font-semibold tabular-nums {{ $low ? 'text-danger' : 'text-ink' }}" data-testid="stock-{{ $item->id }}">{{ $qty($item->stock_quantity) }}</span>
                                    @if ($canManage && $item->is_active)
                                        <button type="button" class="btn-ghost size-8 p-0" wire:click="step({{ $item->id }}, 1)" aria-label="Aumentar stock de {{ $item->name }}" title="Aumentar stock (reposición)"><i class="ph ph-plus" aria-hidden="true"></i></button>
                                    @endif
                                    <span class="text-xs text-mute">{{ $item->unit }}</span>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $qty($item->min_quantity) }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $item->unit_cost !== null ? MoneyFormatter::format($item->unit_cost) : '—' }}</td>
                            <td class="px-4 py-3">
                                @if (! $item->is_active)
                                    <span class="inline-flex items-center rounded-full bg-line px-2.5 py-0.5 text-xs font-semibold text-ink-2">Inactivo</span>
                                @elseif ($low)
                                    <span class="inline-flex items-center rounded-full bg-danger-50 px-2.5 py-0.5 text-xs font-semibold text-danger">Bajo</span>
                                @else
                                    <span class="inline-flex items-center rounded-full bg-ok-50 px-2.5 py-0.5 text-xs font-semibold text-ok">OK</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex flex-wrap justify-end gap-1">
                                    <button type="button" class="btn-ghost text-sm" wire:click="showMovements({{ $item->id }})">Movimientos</button>
                                    @if ($canManage)
                                        @if ($item->is_active)
                                            <button type="button" class="btn-ghost text-sm" wire:click="openAdjust({{ $item->id }})">Ajustar</button>
                                        @endif
                                        <button type="button" class="btn-ghost text-sm" wire:click="startEdit({{ $item->id }})">Editar</button>
                                        <button type="button" class="btn-ghost text-sm" wire:click="toggleActive({{ $item->id }})">{{ $item->is_active ? 'Desactivar' : 'Reactivar' }}</button>
                                        @if ($item->is_active)
                                            <button type="button" class="btn-ghost text-sm text-danger" wire:click="confirmDelete({{ $item->id }})">Eliminar</button>
                                        @endif
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mb-4">{{ $items->links() }}</div>
    @endif

    @if ($movementsItem && $movements)
        <section class="card p-4" aria-labelledby="movimientos-titulo" data-testid="panel-movimientos">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 id="movimientos-titulo" class="text-sm font-semibold text-ink">Movimientos de stock · {{ $movementsItem->name }}</h2>
                    <p class="text-xs text-mute">Stock actual: {{ $qty($movementsItem->stock_quantity) }} {{ $movementsItem->unit }}</p>
                </div>
                <div class="flex items-end gap-2">
                    <div class="w-48">
                        <x-select name="movementReason" label="Motivo" wire:model.live="movementReason" :placeholder="null">
                            <option value="">Todos</option>
                            @foreach ($reasons as $option)
                                <option value="{{ $option->value }}">{{ $option->label() }}</option>
                            @endforeach
                        </x-select>
                    </div>
                    <button type="button" class="btn-outline" wire:click="closeMovements">Cerrar</button>
                </div>
            </div>
            @if ($movements->isEmpty())
                <p class="mt-3 text-sm text-mute">Aún no hay movimientos.</p>
            @else
                <div class="mt-3 overflow-x-auto">
                    <table class="w-full min-w-[640px] text-left text-sm">
                        <caption class="sr-only">Historial de movimientos de {{ $movementsItem->name }}</caption>
                        <thead class="border-b border-line text-xs uppercase tracking-wide text-mute">
                            <tr>
                                <th scope="col" class="px-3 py-2 font-medium">Fecha</th>
                                <th scope="col" class="px-3 py-2 font-medium">Motivo</th>
                                <th scope="col" class="px-3 py-2 text-right font-medium">Cambio</th>
                                <th scope="col" class="px-3 py-2 font-medium">Nota</th>
                                <th scope="col" class="px-3 py-2 font-medium">Usuario</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($movements as $movement)
                                @php($positive = ! str_starts_with((string) $movement->delta, '-'))
                                <tr class="border-t border-line" wire:key="mov-{{ $movement->id }}">
                                    <td class="px-3 py-2 tabular-nums">{{ $movement->created_at?->timezone('America/Lima')->format('d/m/Y H:i') }}</td>
                                    <td class="px-3 py-2"><x-badge-status :status="$movement->reason" /></td>
                                    <td class="px-3 py-2 text-right font-semibold tabular-nums {{ $positive ? 'text-ok' : 'text-danger' }}">{{ $positive ? '+' : '' }}{{ $qty($movement->delta) }}</td>
                                    <td class="px-3 py-2">
                                        {{ $movement->note ?? '' }}
                                        @if ($movement->reference_type === \App\Models\StockMovement::REFERENCE_TREATMENT)
                                            <span class="text-xs text-mute">Tratamiento realizado</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2">{{ $movement->actor?->name ?? 'Sistema' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="mt-3">{{ $movements->links() }}</div>
            @endif
        </section>
    @endif
</div>

<?php

use App\Models\InventoryItem;
use App\Models\Service;
use App\Models\ServiceConsumable;
use App\Models\Supplier;
use App\Services\AuditLogger;
use App\Services\InventoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    public const TABS = [
        'insumos' => 'Insumos',
        'proveedores' => 'Proveedores',
        'consumos' => 'Consumo por servicio',
        'reposicion' => 'Reposición',
    ];

    #[Url(as: 'tab', history: true)]
    public string $tab = 'insumos';

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'proveedor')]
    public string $supplierFilter = '';

    #[Url(as: 'bajo')]
    public bool $onlyLow = false;

    // Formulario de insumo.
    public ?int $itemId = null;

    public string $name = '';

    public string $sku = '';

    public string $unit = 'unidad';

    public string $min_stock = '0';

    public string $cost = '';

    public string $supplier_id = '';

    public string $initial_stock = '';

    // Movimiento (entrada / salida / ajuste).
    public ?int $moveItemId = null;

    public string $moveType = 'in';

    public string $moveQty = '';

    public string $moveCost = '';

    public string $moveReason = '';

    // Proveedor.
    public ?int $supplierId = null;

    public string $sName = '';

    public string $sRuc = '';

    public string $sContact = '';

    public string $sPhone = '';

    public string $sEmail = '';

    // Insumo que consume un servicio.
    public string $cServiceId = '';

    public string $cItemId = '';

    public string $cQty = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('inventory.view'), 403);
        $this->tab = array_key_exists($this->tab, self::TABS) ? $this->tab : 'insumos';
    }

    public function selectTab(string $tab): void
    {
        if (array_key_exists($tab, self::TABS)) {
            $this->tab = $tab;
            $this->moveItemId = null;
            $this->resetErrorBag();
        }
    }

    // ---------- Insumos ----------

    public function editItem(int $id): void
    {
        $this->authorizeManage();
        $item = InventoryItem::query()->findOrFail($id);

        $this->moveItemId = null;
        $this->itemId = $item->id;
        $this->name = $item->name;
        $this->sku = (string) $item->sku;
        $this->unit = $item->unit;
        $this->min_stock = rtrim(rtrim((string) $item->min_stock, '0'), '.') ?: '0';
        $this->cost = (string) $item->cost;
        $this->supplier_id = (string) $item->supplier_id;
        $this->initial_stock = '';
        $this->resetErrorBag();
    }

    public function resetItemForm(): void
    {
        $this->reset('itemId', 'name', 'sku', 'min_stock', 'cost', 'supplier_id', 'initial_stock');
        $this->unit = 'unidad';
        $this->min_stock = '0';
        $this->resetErrorBag();
    }

    public function saveItem(InventoryService $inventory): void
    {
        $this->authorizeManage();
        $clinicId = (int) auth()->user()->clinic_id;

        $validated = $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:150', Rule::unique('inventory_items', 'name')->where('clinic_id', $clinicId)->ignore($this->itemId)],
            'sku' => ['nullable', 'string', 'max:40', Rule::unique('inventory_items', 'sku')->where('clinic_id', $clinicId)->ignore($this->itemId)],
            'unit' => ['required', 'string', 'max:20'],
            'min_stock' => ['required', 'numeric', 'min:0', 'max:999999'],
            'cost' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'supplier_id' => ['nullable', Rule::exists('suppliers', 'id')->where('clinic_id', $clinicId)],
            'initial_stock' => ['nullable', 'numeric', 'min:0', 'max:999999'],
        ], [
            'name.unique' => 'Ya existe un insumo con ese nombre.',
            'sku.unique' => 'Ya existe un insumo con ese código.',
        ], [
            'name' => 'nombre', 'sku' => 'código', 'unit' => 'unidad', 'min_stock' => 'stock mínimo',
            'cost' => 'costo', 'supplier_id' => 'proveedor', 'initial_stock' => 'stock inicial',
        ]);

        $data = [
            'name' => trim($validated['name']),
            'sku' => ($validated['sku'] ?? '') === '' ? null : strtoupper($validated['sku']),
            'unit' => trim($validated['unit']),
            'min_stock' => $validated['min_stock'],
            'cost' => ($validated['cost'] ?? '') === '' ? '0.00' : $validated['cost'],
            'supplier_id' => ($validated['supplier_id'] ?? '') === '' ? null : (int) $validated['supplier_id'],
        ];

        DB::transaction(function () use ($data, $validated, $inventory): void {
            if ($this->itemId) {
                $item = InventoryItem::query()->findOrFail($this->itemId);
                $before = $item->only(['name', 'unit', 'min_stock', 'supplier_id']);
                $item->update($data);
                app(AuditLogger::class)->log('inventory.item_updated', $item, $before, $data);

                return;
            }

            $item = InventoryItem::query()->create($data + ['stock' => 0, 'is_active' => true]);
            app(AuditLogger::class)->log('inventory.item_created', $item, [], ['name' => $item->name]);

            if (($validated['initial_stock'] ?? '') !== '' && (float) $validated['initial_stock'] > 0) {
                $inventory->receive($item, $validated['initial_stock'], auth()->user(), null, 'Stock inicial');
            }
        });

        session()->flash('status', $this->itemId ? 'Insumo actualizado.' : 'Insumo creado.');
        $this->resetItemForm();
    }

    public function toggleItem(int $id): void
    {
        $this->authorizeManage();
        $item = InventoryItem::query()->findOrFail($id);
        $item->update(['is_active' => ! $item->is_active]);
        app(AuditLogger::class)->log('inventory.item_updated', $item, ['is_active' => ! $item->is_active], ['is_active' => $item->is_active]);
    }

    // ---------- Movimientos ----------

    public function startMove(int $id, string $type): void
    {
        $this->authorizeManage();
        abort_unless(in_array($type, ['in', 'out', 'adjustment'], true), 422);
        InventoryItem::query()->findOrFail($id);

        $this->resetItemForm();
        $this->moveItemId = $id;
        $this->moveType = $type;
        $this->reset('moveQty', 'moveCost', 'moveReason');
        $this->resetErrorBag();
    }

    public function cancelMove(): void
    {
        $this->moveItemId = null;
        $this->resetErrorBag();
    }

    public function saveMove(InventoryService $inventory): void
    {
        $this->authorizeManage();
        $item = InventoryItem::query()->findOrFail($this->moveItemId);
        $user = auth()->user();

        match ($this->moveType) {
            'in' => $inventory->receive($item, $this->moveQty, $user, $this->moveCost, $this->moveReason),
            'out' => $inventory->issue($item, $this->moveQty, $user, $this->moveReason),
            'adjustment' => $inventory->adjust($item, $this->moveQty, $user, $this->moveReason),
            default => abort(422),
        };

        session()->flash('status', 'Movimiento registrado.');
        $this->moveItemId = null;
    }

    // ---------- Proveedores ----------

    public function editSupplier(int $id): void
    {
        $this->authorizeManage();
        $supplier = Supplier::query()->findOrFail($id);

        $this->supplierId = $supplier->id;
        $this->sName = $supplier->name;
        $this->sRuc = (string) $supplier->ruc;
        $this->sContact = (string) $supplier->contact_name;
        $this->sPhone = (string) $supplier->phone;
        $this->sEmail = (string) $supplier->email;
        $this->resetErrorBag();
    }

    public function resetSupplierForm(): void
    {
        $this->reset('supplierId', 'sName', 'sRuc', 'sContact', 'sPhone', 'sEmail');
        $this->resetErrorBag();
    }

    public function saveSupplier(): void
    {
        $this->authorizeManage();
        $clinicId = (int) auth()->user()->clinic_id;

        $validated = $this->validate([
            'sName' => ['required', 'string', 'min:2', 'max:150', Rule::unique('suppliers', 'name')->where('clinic_id', $clinicId)->ignore($this->supplierId)],
            'sRuc' => ['nullable', 'digits:11'],
            'sContact' => ['nullable', 'string', 'max:120'],
            'sPhone' => ['nullable', 'string', 'max:30'],
            'sEmail' => ['nullable', 'email', 'max:150'],
        ], [
            'sName.unique' => 'Ya existe un proveedor con ese nombre.',
            'sRuc.digits' => 'El RUC debe tener 11 dígitos.',
        ], [
            'sName' => 'nombre', 'sRuc' => 'RUC', 'sContact' => 'contacto', 'sPhone' => 'teléfono', 'sEmail' => 'correo',
        ]);

        $data = [
            'name' => trim($validated['sName']),
            'ruc' => ($validated['sRuc'] ?? '') ?: null,
            'contact_name' => ($validated['sContact'] ?? '') ?: null,
            'phone' => ($validated['sPhone'] ?? '') ?: null,
            'email' => ($validated['sEmail'] ?? '') ?: null,
        ];

        if ($this->supplierId) {
            $supplier = Supplier::query()->findOrFail($this->supplierId);
            $supplier->update($data);
        } else {
            $supplier = Supplier::query()->create($data + ['is_active' => true]);
        }

        app(AuditLogger::class)->log($this->supplierId ? 'inventory.supplier_updated' : 'inventory.supplier_created', $supplier, [], ['name' => $supplier->name]);
        session()->flash('status', $this->supplierId ? 'Proveedor actualizado.' : 'Proveedor creado.');
        $this->resetSupplierForm();
    }

    public function toggleSupplier(int $id): void
    {
        $this->authorizeManage();
        $supplier = Supplier::query()->findOrFail($id);
        $supplier->update(['is_active' => ! $supplier->is_active]);
    }

    // ---------- Consumo por servicio ----------

    public function saveConsumable(): void
    {
        $this->authorizeManage();
        $clinicId = (int) auth()->user()->clinic_id;

        $validated = $this->validate([
            'cServiceId' => ['required', Rule::exists('services', 'id')->where('clinic_id', $clinicId)],
            'cItemId' => ['required', Rule::exists('inventory_items', 'id')->where('clinic_id', $clinicId)],
            'cQty' => ['required', 'numeric', 'gt:0', 'max:999999'],
        ], [], [
            'cServiceId' => 'servicio', 'cItemId' => 'insumo', 'cQty' => 'cantidad',
        ]);

        $row = ServiceConsumable::query()->updateOrCreate(
            ['service_id' => (int) $validated['cServiceId'], 'inventory_item_id' => (int) $validated['cItemId']],
            ['clinic_id' => $clinicId, 'quantity' => $validated['cQty']],
        );
        app(AuditLogger::class)->log('inventory.consumable_saved', $row, [], ['service_id' => $row->service_id, 'item_id' => $row->inventory_item_id, 'quantity' => (string) $validated['cQty']]);

        $this->reset('cItemId', 'cQty');
        session()->flash('status', 'Consumo guardado.');
    }

    public function removeConsumable(int $id): void
    {
        $this->authorizeManage();
        $row = ServiceConsumable::query()->findOrFail($id);
        app(AuditLogger::class)->log('inventory.consumable_removed', $row, ['service_id' => $row->service_id, 'item_id' => $row->inventory_item_id], []);
        $row->delete();
    }

    private function authorizeManage(): void
    {
        abort_unless(auth()->user()?->can('inventory.manage'), 403);
    }

    public function with(InventoryService $inventory): array
    {
        $term = trim($this->search);

        $items = InventoryItem::query()->with('supplier:id,name')
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$term}%")->orWhere('sku', 'like', "%{$term}%")))
            ->when($this->supplierFilter !== '', fn ($q) => $q->where('supplier_id', (int) $this->supplierFilter))
            ->when($this->onlyLow, fn ($q) => $q->lowStock())
            ->orderBy('name')
            ->limit(300)
            ->get();

        return [
            'tabs' => self::TABS,
            'items' => $this->tab === 'insumos' ? $items : collect(),
            'suppliers' => Supplier::query()->orderBy('name')->get(),
            'lowCount' => InventoryItem::query()->lowStock()->count(),
            'allItems' => InventoryItem::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'unit']),
            'services' => Service::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'consumables' => $this->tab === 'consumos'
                ? ServiceConsumable::query()->with(['service:id,name', 'item:id,name,unit'])->get()->sortBy(fn ($c) => $c->service?->name)->values()
                : collect(),
            'suggestions' => $this->tab === 'reposicion' ? $inventory->reorderSuggestions() : collect(),
            'moveItem' => $this->moveItemId ? InventoryItem::query()->find($this->moveItemId) : null,
            'canManage' => auth()->user()?->can('inventory.manage') ?? false,
        ];
    }
}; ?>

@php
    $fmt = fn ($v) => rtrim(rtrim((string) $v, '0'), '.') ?: '0';
@endphp

<div>
    <x-page-header title="Inventario" subtitle="Insumos, movimientos y reposición. El stock baja solo al marcar un tratamiento como hecho.">
        @if ($lowCount > 0)
            <x-slot:actions>
                <button type="button" wire:click="$set('onlyLow', true); $set('tab', 'insumos')" class="btn-outline text-sm">
                    <i class="ph-duotone ph-warning" aria-hidden="true"></i> {{ $lowCount }} con stock bajo
                </button>
            </x-slot:actions>
        @endif
    </x-page-header>

    @if (session('status'))
        <p class="mb-4 rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif

    <nav class="mb-5 flex flex-wrap gap-2" role="tablist" aria-label="Secciones de inventario">
        @foreach ($tabs as $key => $label)
            <button type="button" role="tab" wire:click="selectTab('{{ $key }}')" aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                class="rounded-full border px-3 py-1.5 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent {{ $tab === $key ? 'border-accent bg-accent/10 text-ink' : 'border-line text-ink-2' }}">
                {{ $label }}
            </button>
        @endforeach
    </nav>

    {{-- ===================== INSUMOS ===================== --}}
    @if ($tab === 'insumos')
        <div class="grid gap-5 nav:grid-cols-[minmax(0,1fr)_340px]">
            <section class="min-w-0 space-y-4" aria-label="Listado de insumos">
                <div class="card flex flex-wrap items-end gap-3 p-4">
                    <div class="min-w-[180px] flex-1">
                        <label for="search" class="field-label">Buscar</label>
                        <input id="search" type="search" wire:model.live.debounce.300ms="search" placeholder="Nombre o código" class="field">
                    </div>
                    <div class="min-w-[160px]">
                        <label for="supplierFilter" class="field-label">Proveedor</label>
                        <select id="supplierFilter" wire:model.live="supplierFilter" class="field pr-9">
                            <option value="">Todos</option>
                            @foreach ($suppliers as $supplier)
                                <option value="{{ $supplier->id }}">{{ $supplier->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <label class="flex items-center gap-2 pb-2 text-sm text-ink">
                        <input type="checkbox" wire:model.live="onlyLow" class="size-4 accent-[var(--color-primary,#0E7490)]"> Solo stock bajo
                    </label>
                </div>

                @if ($items->isEmpty())
                    <div class="card">
                        <x-empty-state icon="ph-package" title="No hay insumos para mostrar">
                            Crea el primer insumo con el formulario, o cambia los filtros.
                        </x-empty-state>
                    </div>
                @else
                    <div class="card overflow-x-auto">
                        <table class="w-full min-w-[720px] text-left text-sm">
                            <caption class="sr-only">Insumos</caption>
                            <thead class="text-xs uppercase tracking-wide text-mute">
                                <tr>
                                    <th scope="col" class="px-4 py-2 font-medium">Insumo</th>
                                    <th scope="col" class="px-4 py-2 font-medium">Proveedor</th>
                                    <th scope="col" class="px-4 py-2 text-right font-medium">Stock</th>
                                    <th scope="col" class="px-4 py-2 text-right font-medium">Mínimo</th>
                                    <th scope="col" class="px-4 py-2 text-right font-medium">Costo</th>
                                    <th scope="col" class="px-4 py-2"><span class="sr-only">Acciones</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($items as $item)
                                    <tr class="border-t border-line {{ $item->is_active ? '' : 'opacity-60' }}" wire:key="item-{{ $item->id }}">
                                        <td class="px-4 py-2 text-ink">
                                            {{ $item->name }}
                                            @if ($item->sku)<span class="ml-1 font-mono text-xs text-mute">{{ $item->sku }}</span>@endif
                                            @unless ($item->is_active)<span class="ml-1 text-xs text-mute">(inactivo)</span>@endunless
                                        </td>
                                        <td class="px-4 py-2 text-ink-2">{{ $item->supplier?->name ?? '—' }}</td>
                                        <td class="px-4 py-2 text-right tabular-nums">
                                            <span class="{{ $item->isLow() ? 'font-semibold text-danger' : 'text-ink' }}">{{ $fmt($item->stock) }}</span>
                                            <span class="text-xs text-mute">{{ $item->unit }}</span>
                                            @if ($item->isLow())<span class="ml-1 inline-flex rounded-full bg-danger-50 px-2 py-0.5 text-xs font-semibold text-danger">Bajo</span>@endif
                                        </td>
                                        <td class="px-4 py-2 text-right tabular-nums text-ink-2">{{ $fmt($item->min_stock) }}</td>
                                        <td class="px-4 py-2 text-right tabular-nums text-ink-2">S/ {{ $item->cost }}</td>
                                        <td class="px-4 py-2 text-right whitespace-nowrap">
                                            <a href="{{ route('inventory.kardex', $item->id) }}" wire:navigate class="btn-ghost text-sm">Kardex</a>
                                            @if ($canManage)
                                                <button type="button" wire:click="startMove({{ $item->id }}, 'in')" class="btn-ghost text-sm">Entrada</button>
                                                <button type="button" wire:click="startMove({{ $item->id }}, 'out')" class="btn-ghost text-sm">Salida</button>
                                                <button type="button" wire:click="startMove({{ $item->id }}, 'adjustment')" class="btn-ghost text-sm">Ajustar</button>
                                                <button type="button" wire:click="editItem({{ $item->id }})" class="btn-ghost text-sm">Editar</button>
                                                <button type="button" wire:click="toggleItem({{ $item->id }})" class="btn-ghost text-sm">{{ $item->is_active ? 'Desactivar' : 'Activar' }}</button>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            @if ($canManage)
                <aside class="space-y-4 nav:sticky nav:top-6 nav:self-start">
                    @if ($moveItem)
                        <form wire:submit="saveMove" class="card space-y-4 p-5" novalidate>
                            <h2 class="font-bold text-ink">
                                {{ ['in' => 'Entrada', 'out' => 'Salida', 'adjustment' => 'Ajuste de stock'][$moveType] }}: {{ $moveItem->name }}
                            </h2>
                            <p class="text-sm text-mute">Stock actual: {{ $fmt($moveItem->stock) }} {{ $moveItem->unit }}</p>

                            <x-form-error-summary />

                            <x-input name="quantity" type="text" inputmode="decimal"
                                :label="$moveType === 'adjustment' ? 'Stock contado ('.$moveItem->unit.')' : 'Cantidad ('.$moveItem->unit.')'"
                                wire:model="moveQty" />
                            @if ($moveType === 'in')
                                <x-money name="unit_cost" label="Costo unitario (opcional)" wire:model="moveCost" hint="Actualiza el costo del insumo." />
                            @endif
                            <x-input name="reason" label="Motivo{{ $moveType === 'in' ? ' (opcional)' : '' }}" wire:model="moveReason" maxlength="255"
                                :hint="$moveType === 'in' ? 'Ej.: compra, factura F001-123' : 'Ej.: vencido, conteo físico, uso en limpieza'" />

                            <div class="flex flex-wrap gap-2">
                                <button type="submit" class="btn-primary" wire:loading.attr="disabled">Registrar</button>
                                <button type="button" wire:click="cancelMove" class="btn-outline">Cancelar</button>
                            </div>
                        </form>
                    @else
                        <form wire:submit="saveItem" class="card space-y-4 p-5" novalidate>
                            <h2 class="font-bold text-ink">{{ $itemId ? 'Editar insumo' : 'Nuevo insumo' }}</h2>

                            <x-form-error-summary />

                            <x-input name="name" label="Nombre" wire:model="name" maxlength="150" />
                            <div class="grid gap-4 sm:grid-cols-2 nav:grid-cols-1">
                                <x-input name="sku" label="Código (opcional)" wire:model="sku" maxlength="40" />
                                <x-input name="unit" label="Unidad" wire:model="unit" maxlength="20" hint="Ej.: unidad, caja, ml, g" />
                            </div>
                            <div class="grid gap-4 sm:grid-cols-2 nav:grid-cols-1">
                                <x-input name="min_stock" label="Stock mínimo" wire:model="min_stock" inputmode="decimal" />
                                <x-money name="cost" label="Costo unitario" wire:model="cost" />
                            </div>
                            <x-select name="supplier_id" label="Proveedor" wire:model="supplier_id" placeholder="Sin proveedor">
                                @foreach ($suppliers->where('is_active', true) as $supplier)
                                    <option value="{{ $supplier->id }}">{{ $supplier->name }}</option>
                                @endforeach
                            </x-select>
                            @unless ($itemId)
                                <x-input name="initial_stock" label="Stock inicial (opcional)" wire:model="initial_stock" inputmode="decimal" />
                            @endunless

                            <div class="flex flex-wrap gap-2">
                                <button type="submit" class="btn-primary" wire:loading.attr="disabled">{{ $itemId ? 'Guardar cambios' : 'Crear insumo' }}</button>
                                @if ($itemId)
                                    <button type="button" wire:click="resetItemForm" class="btn-outline">Cancelar</button>
                                @endif
                            </div>
                        </form>
                    @endif
                </aside>
            @endif
        </div>
    @endif

    {{-- ===================== PROVEEDORES ===================== --}}
    @if ($tab === 'proveedores')
        <div class="grid gap-5 nav:grid-cols-[minmax(0,1fr)_340px]">
            <section class="min-w-0" aria-label="Proveedores">
                @if ($suppliers->isEmpty())
                    <div class="card">
                        <x-empty-state icon="ph-truck" title="Todavía no hay proveedores">
                            Registra a quién compras tus insumos para ubicarlos rápido al reponer.
                        </x-empty-state>
                    </div>
                @else
                    <div class="card overflow-x-auto">
                        <table class="w-full min-w-[640px] text-left text-sm">
                            <caption class="sr-only">Proveedores</caption>
                            <thead class="text-xs uppercase tracking-wide text-mute">
                                <tr>
                                    <th scope="col" class="px-4 py-2 font-medium">Proveedor</th>
                                    <th scope="col" class="px-4 py-2 font-medium">RUC</th>
                                    <th scope="col" class="px-4 py-2 font-medium">Contacto</th>
                                    <th scope="col" class="px-4 py-2"><span class="sr-only">Acciones</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($suppliers as $supplier)
                                    <tr class="border-t border-line {{ $supplier->is_active ? '' : 'opacity-60' }}" wire:key="sup-{{ $supplier->id }}">
                                        <td class="px-4 py-2 text-ink">{{ $supplier->name }}@unless ($supplier->is_active) <span class="text-xs text-mute">(inactivo)</span>@endunless</td>
                                        <td class="px-4 py-2 font-mono text-xs text-ink-2">{{ $supplier->ruc ?? '—' }}</td>
                                        <td class="px-4 py-2 text-ink-2">{{ collect([$supplier->contact_name, $supplier->phone, $supplier->email])->filter()->implode(' · ') ?: '—' }}</td>
                                        <td class="px-4 py-2 text-right whitespace-nowrap">
                                            @if ($canManage)
                                                <button type="button" wire:click="editSupplier({{ $supplier->id }})" class="btn-ghost text-sm">Editar</button>
                                                <button type="button" wire:click="toggleSupplier({{ $supplier->id }})" class="btn-ghost text-sm">{{ $supplier->is_active ? 'Desactivar' : 'Activar' }}</button>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            @if ($canManage)
                <aside class="nav:sticky nav:top-6 nav:self-start">
                    <form wire:submit="saveSupplier" class="card space-y-4 p-5" novalidate>
                        <h2 class="font-bold text-ink">{{ $supplierId ? 'Editar proveedor' : 'Nuevo proveedor' }}</h2>
                        <x-form-error-summary />
                        <x-input name="sName" label="Nombre" wire:model="sName" maxlength="150" />
                        <x-input name="sRuc" label="RUC (opcional)" wire:model="sRuc" maxlength="11" inputmode="numeric" />
                        <x-input name="sContact" label="Contacto" wire:model="sContact" maxlength="120" />
                        <x-input name="sPhone" label="Teléfono" wire:model="sPhone" maxlength="30" />
                        <x-input name="sEmail" type="email" label="Correo" wire:model="sEmail" maxlength="150" />
                        <div class="flex flex-wrap gap-2">
                            <button type="submit" class="btn-primary" wire:loading.attr="disabled">{{ $supplierId ? 'Guardar cambios' : 'Crear proveedor' }}</button>
                            @if ($supplierId)
                                <button type="button" wire:click="resetSupplierForm" class="btn-outline">Cancelar</button>
                            @endif
                        </div>
                    </form>
                </aside>
            @endif
        </div>
    @endif

    {{-- ===================== CONSUMO POR SERVICIO ===================== --}}
    @if ($tab === 'consumos')
        <div class="grid gap-5 nav:grid-cols-[minmax(0,1fr)_340px]">
            <section class="min-w-0" aria-label="Insumos por servicio">
                @if ($consumables->isEmpty())
                    <div class="card">
                        <x-empty-state icon="ph-first-aid-kit" title="Ningún servicio descuenta insumos">
                            Indica qué insumos usa cada servicio y su stock bajará al marcar el tratamiento como hecho.
                        </x-empty-state>
                    </div>
                @else
                    <div class="card overflow-x-auto">
                        <table class="w-full min-w-[560px] text-left text-sm">
                            <caption class="sr-only">Consumo de insumos por servicio</caption>
                            <thead class="text-xs uppercase tracking-wide text-mute">
                                <tr>
                                    <th scope="col" class="px-4 py-2 font-medium">Servicio</th>
                                    <th scope="col" class="px-4 py-2 font-medium">Insumo</th>
                                    <th scope="col" class="px-4 py-2 text-right font-medium">Cantidad por unidad</th>
                                    <th scope="col" class="px-4 py-2"><span class="sr-only">Acciones</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($consumables as $row)
                                    <tr class="border-t border-line" wire:key="cons-{{ $row->id }}">
                                        <td class="px-4 py-2 text-ink">{{ $row->service?->name }}</td>
                                        <td class="px-4 py-2 text-ink-2">{{ $row->item?->name }}</td>
                                        <td class="px-4 py-2 text-right tabular-nums">{{ $fmt($row->quantity) }} <span class="text-xs text-mute">{{ $row->item?->unit }}</span></td>
                                        <td class="px-4 py-2 text-right">
                                            @if ($canManage)
                                                <button type="button" wire:click="removeConsumable({{ $row->id }})" wire:confirm="¿Quitar este insumo del servicio?" class="btn-ghost text-sm">Quitar</button>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            @if ($canManage)
                <aside class="nav:sticky nav:top-6 nav:self-start">
                    <form wire:submit="saveConsumable" class="card space-y-4 p-5" novalidate>
                        <h2 class="font-bold text-ink">Asignar insumo a un servicio</h2>
                        <x-form-error-summary />
                        <x-select name="cServiceId" label="Servicio" wire:model="cServiceId" placeholder="Elige un servicio">
                            @foreach ($services as $service)
                                <option value="{{ $service->id }}">{{ $service->name }}</option>
                            @endforeach
                        </x-select>
                        <x-select name="cItemId" label="Insumo" wire:model="cItemId" placeholder="Elige un insumo">
                            @foreach ($allItems as $option)
                                <option value="{{ $option->id }}">{{ $option->name }} ({{ $option->unit }})</option>
                            @endforeach
                        </x-select>
                        <x-input name="cQty" label="Cantidad por cada unidad del servicio" wire:model="cQty" inputmode="decimal" hint="Si ya existe la pareja, se actualiza la cantidad." />
                        <button type="submit" class="btn-primary" wire:loading.attr="disabled">Guardar</button>
                    </form>
                </aside>
            @endif
        </div>
    @endif

    {{-- ===================== REPOSICIÓN ===================== --}}
    @if ($tab === 'reposicion')
        <p class="mb-3 text-sm text-mute">Según el consumo de los últimos {{ \App\Services\InventoryService::REORDER_WINDOW_DAYS }} días: cubre {{ \App\Services\InventoryService::REORDER_COVER_DAYS }} días de uso más el stock mínimo.</p>
        @if ($suggestions->isEmpty())
            <div class="card">
                <x-empty-state icon="ph-check-circle" title="Nada que reponer por ahora">
                    Los insumos activos tienen stock suficiente para el consumo reciente.
                </x-empty-state>
            </div>
        @else
            <div class="card overflow-x-auto">
                <table class="w-full min-w-[720px] text-left text-sm">
                    <caption class="sr-only">Sugerencia de reposición</caption>
                    <thead class="text-xs uppercase tracking-wide text-mute">
                        <tr>
                            <th scope="col" class="px-4 py-2 font-medium">Insumo</th>
                            <th scope="col" class="px-4 py-2 font-medium">Proveedor</th>
                            <th scope="col" class="px-4 py-2 text-right font-medium">Stock</th>
                            <th scope="col" class="px-4 py-2 text-right font-medium">Consumo 90 d</th>
                            <th scope="col" class="px-4 py-2 text-right font-medium">Cubre (días)</th>
                            <th scope="col" class="px-4 py-2 text-right font-medium">Sugerido</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($suggestions as $row)
                            <tr class="border-t border-line" wire:key="sug-{{ $row['item']->id }}">
                                <td class="px-4 py-2 text-ink">{{ $row['item']->name }}</td>
                                <td class="px-4 py-2 text-ink-2">{{ $row['item']->supplier?->name ?? '—' }}</td>
                                <td class="px-4 py-2 text-right tabular-nums">{{ $fmt($row['item']->stock) }} <span class="text-xs text-mute">{{ $row['item']->unit }}</span></td>
                                <td class="px-4 py-2 text-right tabular-nums text-ink-2">{{ $fmt($row['used']) }}</td>
                                <td class="px-4 py-2 text-right tabular-nums text-ink-2">{{ $row['days_cover'] ?? '—' }}</td>
                                <td class="px-4 py-2 text-right font-semibold tabular-nums text-ink">{{ $row['suggested'] }} <span class="text-xs font-normal text-mute">{{ $row['item']->unit }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endif
</div>

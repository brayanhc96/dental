<?php

use App\Models\InventoryItem;
use App\Models\Service;
use App\Models\TreatmentConsumable;
use App\Services\TreatmentConsumableService;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    #[Url(as: 'tratamiento', history: true)]
    public string $serviceFilter = '';

    #[Url(as: 'articulo', history: true)]
    public string $itemFilter = '';

    /** Búsqueda que acota las listas del formulario (tratamientos y artículos). */
    public string $pickerSearch = '';

    /** @var array<string, string> */
    public array $form = ['service_id' => '', 'inventory_item_id' => '', 'quantity' => '1', 'note' => ''];

    public bool $showForm = false;

    public ?int $editingId = null;

    /** @var array<string, string> */
    public array $edit = ['quantity' => '', 'note' => ''];

    public ?int $deletingId = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('treatment_consumables.view'), 403);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['serviceFilter', 'itemFilter'], true)) {
            $this->resetPage();
        }
    }

    private function authorizeManage(): void
    {
        abort_unless(auth()->user()?->can('treatment_consumables.manage'), 403);
    }

    public function openCreate(): void
    {
        $this->authorizeManage();
        $this->form = ['service_id' => '', 'inventory_item_id' => '', 'quantity' => '1', 'note' => ''];
        $this->pickerSearch = '';
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function cancelCreate(): void
    {
        $this->showForm = false;
        $this->resetErrorBag();
    }

    public function create(TreatmentConsumableService $links): void
    {
        $this->authorizeManage();
        $this->resetErrorBag();

        try {
            $links->create($this->form['service_id'] ?: null, $this->form['inventory_item_id'] ?: null, (string) $this->form['quantity'], $this->form['note'] ?? null);
        } catch (ValidationException $e) {
            $this->setErrorBag(collect($e->errors())->mapWithKeys(fn (array $m, string $k) => ['form.'.$k => $m])->all());

            return;
        }

        $this->showForm = false;
        session()->flash('status', 'Consumible vinculado.');
    }

    public function startEdit(int $id): void
    {
        $this->authorizeManage();
        $link = TreatmentConsumable::query()->findOrFail($id);
        $this->editingId = $link->id;
        $this->edit = ['quantity' => (string) $link->quantity, 'note' => (string) $link->note];
        $this->resetErrorBag();
    }

    public function cancelEdit(): void
    {
        $this->editingId = null;
        $this->resetErrorBag();
    }

    public function saveEdit(TreatmentConsumableService $links): void
    {
        $this->authorizeManage();
        $this->resetErrorBag();

        try {
            $links->update(TreatmentConsumable::query()->findOrFail($this->editingId), (string) $this->edit['quantity'], $this->edit['note'] ?? null);
        } catch (ValidationException $e) {
            $this->setErrorBag(collect($e->errors())->mapWithKeys(fn (array $m, string $k) => ['edit.'.$k => $m])->all());

            return;
        }

        $this->editingId = null;
        session()->flash('status', 'Consumible actualizado.');
    }

    public function confirmDelete(int $id): void
    {
        $this->authorizeManage();
        $this->deletingId = TreatmentConsumable::query()->findOrFail($id)->id;
    }

    public function cancelDelete(): void
    {
        $this->deletingId = null;
    }

    public function delete(TreatmentConsumableService $links): void
    {
        $this->authorizeManage();
        $links->delete(TreatmentConsumable::query()->findOrFail($this->deletingId));
        $this->deletingId = null;
        session()->flash('status', 'Consumible desvinculado.');
    }

    public function with(): array
    {
        $needle = trim($this->pickerSearch);
        $like = '%'.addcslashes($needle, '%_\\').'%';

        $links = TreatmentConsumable::query()
            ->with(['service:id,code,name,deleted_at', 'item:id,name,unit,is_active'])
            ->when(ctype_digit($this->serviceFilter), fn ($q) => $q->where('service_id', (int) $this->serviceFilter))
            ->when(ctype_digit($this->itemFilter), fn ($q) => $q->where('inventory_item_id', (int) $this->itemFilter))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(50);

        $canManage = (bool) auth()->user()?->can('treatment_consumables.manage');

        return [
            'links' => $links,
            'canManage' => $canManage,
            'filterServices' => Service::query()->whereIn('id', TreatmentConsumable::query()->select('service_id'))->orderBy('name')->get(['id', 'code', 'name']),
            'filterItems' => InventoryItem::query()->whereIn('id', TreatmentConsumable::query()->select('inventory_item_id'))->orderBy('name')->get(['id', 'name']),
            'pickServices' => $canManage && $this->showForm ? Service::query()->where('is_active', true)
                ->when($needle !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('code', 'like', $like)))
                ->orderBy('name')->limit(100)->get(['id', 'code', 'name']) : collect(),
            'pickItems' => $canManage && $this->showForm ? InventoryItem::query()->active()
                ->when($needle !== '', fn ($q) => $q->where('name', 'like', $like))
                ->orderBy('name')->limit(100)->get(['id', 'name', 'unit']) : collect(),
            'deletingLink' => $this->deletingId !== null ? TreatmentConsumable::query()->with(['service:id,name,deleted_at', 'item:id,name'])->find($this->deletingId) : null,
        ];
    }
}; ?>

@php
    $qty = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, '.', ','), '0'), '.');
@endphp

<div>
    <x-page-header title="Insumos por tratamiento" subtitle="Qué artículos del inventario consume cada tratamiento del catálogo y en qué cantidad. Al marcar un tratamiento como hecho, se descuentan del stock." :back="route('inventory.index')">
        @if ($canManage)
            <x-slot:actions>
                <button type="button" class="btn-primary" wire:click="openCreate" data-testid="vincular-consumible">Vincular consumible</button>
            </x-slot:actions>
        @endif
    </x-page-header>

    @if (session('status'))
        <p class="mb-4 rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif

    @if ($canManage && $showForm)
        <form wire:submit="create" class="card mb-4 grid gap-3 p-4 sm:grid-cols-2 nav:grid-cols-4" aria-label="Vincular consumible" novalidate>
            <div class="flex flex-wrap items-center justify-between gap-2 sm:col-span-2 nav:col-span-4">
                <p class="text-sm font-semibold text-ink">Vincular consumible</p>
                <button type="button" class="btn-ghost text-sm" wire:click="cancelCreate">Cancelar</button>
            </div>
            <div class="sm:col-span-2 nav:col-span-4">
                <x-input name="pickerSearch" label="Buscar" placeholder="Buscar tratamientos o artículos…" hint="Acota las dos listas de abajo." wire:model.live.debounce.300ms="pickerSearch" />
            </div>
            <div class="sm:col-span-2">
                <x-select name="form.service_id" label="Tratamiento" wire:model="form.service_id" placeholder="Elige un tratamiento">
                    @forelse ($pickServices as $service)
                        <option value="{{ $service->id }}">{{ $service->name }}{{ $service->code ? ' ('.$service->code.')' : '' }}</option>
                    @empty
                        <option value="" disabled>Sin coincidencias</option>
                    @endforelse
                </x-select>
            </div>
            <div class="sm:col-span-2">
                <x-select name="form.inventory_item_id" label="Artículo de inventario" wire:model="form.inventory_item_id" placeholder="Elige un artículo">
                    @forelse ($pickItems as $option)
                        <option value="{{ $option->id }}">{{ $option->name }} ({{ $option->unit }})</option>
                    @empty
                        <option value="" disabled>Sin coincidencias</option>
                    @endforelse
                </x-select>
            </div>
            <x-input name="form.quantity" label="Cantidad" inputmode="decimal" hint="Por cada tratamiento realizado." wire:model="form.quantity" />
            <div class="sm:col-span-2">
                <x-input name="form.note" label="Nota" hint="Opcional. Ej.: «por sesión»." wire:model="form.note" />
            </div>
            <div class="flex flex-col justify-end">
                <button type="submit" class="btn-primary w-full" data-testid="guardar-consumible">Vincular consumible</button>
            </div>
        </form>
    @endif

    @if ($canManage && $deletingLink)
        <div class="card mb-4 flex flex-wrap items-center justify-between gap-3 p-4" role="alertdialog" aria-labelledby="desvincular-titulo">
            <p id="desvincular-titulo" class="text-sm text-ink">¿Quitar el vínculo «{{ $deletingLink->service?->name }} → {{ $deletingLink->item?->name }}»? El tratamiento ya no descontará este artículo.</p>
            <div class="flex gap-2">
                <button type="button" class="btn-danger" wire:click="delete">Desvincular</button>
                <button type="button" class="btn-outline" wire:click="cancelDelete">Cancelar</button>
            </div>
        </div>
    @endif

    <form class="card mb-4 grid gap-3 p-4 sm:grid-cols-2" role="search" aria-label="Filtrar vínculos" novalidate>
        <x-select name="serviceFilter" label="Tratamiento" wire:model.live="serviceFilter" :placeholder="null">
            <option value="">Todos</option>
            @foreach ($filterServices as $service)
                <option value="{{ $service->id }}">{{ $service->name }}</option>
            @endforeach
        </x-select>
        <x-select name="itemFilter" label="Artículo" wire:model.live="itemFilter" :placeholder="null">
            <option value="">Todos</option>
            @foreach ($filterItems as $option)
                <option value="{{ $option->id }}">{{ $option->name }}</option>
            @endforeach
        </x-select>
    </form>

    @if ($links->isEmpty())
        <div class="card">
            <x-empty-state icon="ph-link" title="Aún no hay vínculos">
                @if ($canManage)
                    Usa «Vincular consumible» para asociar un tratamiento con un artículo.
                @else
                    El administrador todavía no asoció insumos a los tratamientos.
                @endif
            </x-empty-state>
        </div>
    @else
        <div class="card overflow-x-auto">
            <table class="w-full min-w-[720px] text-left text-sm">
                <caption class="sr-only">Insumos por tratamiento</caption>
                <thead class="border-b border-line text-xs uppercase tracking-wide text-mute">
                    <tr>
                        <th scope="col" class="px-4 py-3 font-medium">Tratamiento</th>
                        <th scope="col" class="px-4 py-3 font-medium">Artículo de inventario</th>
                        <th scope="col" class="px-4 py-3 font-medium">Cantidad</th>
                        <th scope="col" class="px-4 py-3 font-medium">Nota</th>
                        <th scope="col" class="px-4 py-3"><span class="sr-only">Acciones</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($links as $link)
                        <tr class="border-t border-line" wire:key="link-{{ $link->id }}">
                            <td class="px-4 py-3">
                                <span class="font-medium text-ink">{{ $link->service?->name ?? '—' }}</span>
                                @if ($link->service?->code)
                                    <p class="text-xs text-mute">{{ $link->service->code }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                {{ $link->item?->name ?? '—' }}
                                @if ($link->item && ! $link->item->is_active)
                                    <span class="ml-1 inline-flex items-center rounded-full bg-line px-2 py-0.5 text-xs font-semibold text-ink-2">Inactivo</span>
                                @endif
                            </td>
                            @if ($editingId === $link->id)
                                <td class="px-4 py-3" colspan="3">
                                    <form wire:submit="saveEdit" class="grid gap-2 sm:grid-cols-[8rem_1fr_auto_auto] sm:items-end" aria-label="Editar consumible" novalidate>
                                        <x-input name="edit.quantity" label="Cantidad" inputmode="decimal" wire:model="edit.quantity" />
                                        <x-input name="edit.note" label="Nota" wire:model="edit.note" />
                                        <button type="submit" class="btn-primary">Guardar</button>
                                        <button type="button" class="btn-outline" wire:click="cancelEdit">Cancelar</button>
                                    </form>
                                </td>
                            @else
                                <td class="px-4 py-3 tabular-nums"><span class="font-semibold text-ink">{{ $qty($link->quantity) }}</span> <span class="text-xs text-mute">{{ $link->item?->unit }}</span></td>
                                <td class="px-4 py-3 text-ink-2">{{ $link->note }}</td>
                                <td class="px-4 py-3 text-right">
                                    @if ($canManage)
                                        <div class="flex justify-end gap-1">
                                            <button type="button" class="btn-ghost text-sm" wire:click="startEdit({{ $link->id }})">Editar</button>
                                            <button type="button" class="btn-ghost text-sm text-danger" wire:click="confirmDelete({{ $link->id }})">Desvincular</button>
                                        </div>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $links->links() }}</div>
    @endif
</div>

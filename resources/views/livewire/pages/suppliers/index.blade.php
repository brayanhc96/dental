<?php

use App\Services\SupplierService;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    #[Url(as: 'buscar', history: true)]
    public string $search = '';

    /** '' = todos · 'si' = solo preferidos · 'no' = no preferidos */
    #[Url(as: 'preferido', history: true)]
    public string $preferred = '';

    #[Url(as: 'inactivos', history: true)]
    public bool $includeInactive = false;

    /** @var array<string, mixed> */
    public array $form = [];

    public ?int $editingId = null;

    public bool $showForm = false;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('suppliers.view'), 403);
        $this->resetForm();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'preferred', 'includeInactive'], true)) {
            $this->resetPage();
        }
    }

    private function authorizeManage(): void
    {
        abort_unless(auth()->user()?->can('suppliers.manage'), 403);
    }

    private function resetForm(): void
    {
        $this->form = [
            'name' => '', 'phone' => '', 'email' => '', 'address' => '', 'notes' => '',
            'website' => '', 'payment_terms' => '', 'lead_time_days' => '', 'is_preferred' => false,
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

    public function startEdit(int $id, SupplierService $suppliers): void
    {
        $this->authorizeManage();
        $supplier = $suppliers->find($id);
        $contact = $supplier->contact;

        $this->editingId = $supplier->id;
        $this->form = [
            'name' => $contact->name,
            'phone' => (string) $contact->phone,
            'email' => (string) $contact->email,
            'address' => (string) $contact->address,
            'notes' => (string) $contact->notes,
            'website' => (string) $supplier->website,
            'payment_terms' => (string) $supplier->payment_terms,
            'lead_time_days' => $supplier->lead_time_days === null ? '' : (string) $supplier->lead_time_days,
            'is_preferred' => $supplier->is_preferred,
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

    public function save(SupplierService $suppliers): void
    {
        $this->authorizeManage();
        $this->resetErrorBag();

        try {
            if ($this->editingId !== null) {
                $suppliers->update($suppliers->find($this->editingId), $this->form);
            } else {
                $suppliers->create($this->form);
            }
        } catch (ValidationException $e) {
            $this->setErrorBag(collect($e->errors())->mapWithKeys(fn (array $m, string $k) => ['form.'.$k => $m])->all());

            return;
        }

        $message = $this->editingId !== null ? 'Proveedor actualizado.' : 'Proveedor añadido.';
        $this->cancelForm();
        session()->flash('status', $message);
    }

    public function toggleActive(int $id, SupplierService $suppliers): void
    {
        $this->authorizeManage();
        $supplier = $suppliers->find($id);
        $active = ! $supplier->contact->is_active;
        $suppliers->setActive($supplier, $active);
        session()->flash('status', $active ? 'Proveedor reactivado.' : 'Proveedor desactivado. Su historial se conserva.');
    }

    public function with(SupplierService $suppliers): array
    {
        $preferred = match ($this->preferred) {
            'si' => true,
            'no' => false,
            default => null,
        };

        return [
            'suppliers' => $suppliers->list($this->search, $preferred, $this->includeInactive),
            'canManage' => (bool) auth()->user()?->can('suppliers.manage'),
            'canSeePrices' => (bool) auth()->user()?->can('supplier_items.view'),
            'hasFilters' => trim($this->search) !== '' || $preferred !== null || $this->includeInactive,
        ];
    }
}; ?>

<div>
    <x-page-header title="Proveedores" subtitle="Empresas a las que el consultorio compra insumos: datos de contacto, condiciones de pago y plazo de entrega.">
        <x-slot:actions>
            @if ($canSeePrices)
                <a href="{{ route('suppliers.items') }}" class="btn-ghost" wire:navigate data-testid="ver-precios">Precios por insumo</a>
            @endif
            @if ($canManage)
                <button type="button" class="btn-primary" wire:click="openCreate" data-testid="nuevo-proveedor">Añadir proveedor</button>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if (session('status'))
        <p class="mb-4 rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif

    @if ($canManage && $showForm)
        <form wire:submit="save" class="card mb-4 grid gap-3 p-4 sm:grid-cols-2 nav:grid-cols-4" aria-label="{{ $editingId !== null ? 'Editar proveedor' : 'Añadir proveedor' }}" novalidate>
            <div class="flex flex-wrap items-center justify-between gap-2 sm:col-span-2 nav:col-span-4">
                <p class="text-sm font-semibold text-ink">{{ $editingId !== null ? 'Editar proveedor' : 'Añadir proveedor' }}</p>
                <button type="button" class="btn-ghost text-sm" wire:click="cancelForm">Cancelar</button>
            </div>
            <div class="sm:col-span-2">
                <x-input name="form.name" label="Nombre" wire:model="form.name" />
            </div>
            <x-input name="form.phone" label="Teléfono" inputmode="tel" wire:model="form.phone" />
            <x-input name="form.email" label="Correo" type="email" wire:model="form.email" />
            <div class="sm:col-span-2">
                <x-input name="form.address" label="Dirección" wire:model="form.address" />
            </div>
            <div class="sm:col-span-2">
                <x-input name="form.website" label="Sitio web" inputmode="url" hint="Opcional." wire:model="form.website" />
            </div>
            <x-input name="form.payment_terms" label="Condiciones de pago" placeholder="Ej.: contado, 30 días" wire:model="form.payment_terms" />
            <x-input name="form.lead_time_days" label="Plazo de entrega (días)" type="number" min="0" step="1" inputmode="numeric" wire:model="form.lead_time_days" />
            <div class="sm:col-span-2 nav:col-span-2">
                <x-textarea name="form.notes" label="Notas" rows="2" hint="Opcional." wire:model="form.notes" />
            </div>
            <label class="flex items-center gap-2 text-sm text-ink nav:self-end nav:pb-2">
                <input type="checkbox" wire:model="form.is_preferred" class="size-4 rounded-[4px] border-line-field text-accent focus:ring-accent" data-testid="preferido">
                Proveedor preferido
            </label>
            <div class="flex flex-col justify-end">
                <button type="submit" class="btn-primary w-full" data-testid="guardar-proveedor">{{ $editingId !== null ? 'Guardar cambios' : 'Añadir proveedor' }}</button>
            </div>
        </form>
    @endif

    <form class="card mb-4 grid gap-3 p-4 sm:grid-cols-2 nav:grid-cols-4 nav:items-end" role="search" aria-label="Filtrar proveedores" novalidate>
        <x-input name="search" label="Buscar" placeholder="Nombre, teléfono o correo" wire:model.live.debounce.300ms="search" />
        <x-select name="preferred" label="Preferido" wire:model.live="preferred" :placeholder="null">
            <option value="">Todos</option>
            <option value="si">Solo preferidos</option>
            <option value="no">No preferidos</option>
        </x-select>
        <label class="flex items-center gap-2 pb-2 text-sm text-ink">
            <input type="checkbox" wire:model.live="includeInactive" class="size-4 rounded-[4px] border-line-field text-accent focus:ring-accent">
            Mostrar inactivos
        </label>
        <div class="flex items-center pb-1">
            @if ($hasFilters)
                <button type="button" class="btn-ghost text-sm" wire:click="$set('search', ''); $set('preferred', ''); $set('includeInactive', false)">Limpiar filtros</button>
            @endif
        </div>
    </form>

    @if ($suppliers->isEmpty())
        <div class="card mb-4">
            <x-empty-state icon="ph-truck" title="No hay proveedores con estos filtros">
                @if ($canManage)
                    Añade tu primer proveedor con «Añadir proveedor».
                @else
                    Prueba con otros filtros.
                @endif
            </x-empty-state>
        </div>
    @else
        <div class="card mb-4 overflow-x-auto">
            <table class="w-full min-w-[860px] text-left text-sm">
                <caption class="sr-only">Proveedores</caption>
                <thead class="border-b border-line text-xs uppercase tracking-wide text-mute">
                    <tr>
                        <th scope="col" class="px-4 py-3 font-medium">Nombre</th>
                        <th scope="col" class="px-4 py-3 font-medium">Teléfono</th>
                        <th scope="col" class="px-4 py-3 font-medium">Correo</th>
                        <th scope="col" class="px-4 py-3 font-medium">Condiciones de pago</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium">Plazo</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium">Insumos</th>
                        <th scope="col" class="px-4 py-3 font-medium">Estado</th>
                        <th scope="col" class="px-4 py-3"><span class="sr-only">Acciones</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($suppliers as $supplier)
                        @php($contact = $supplier->contact)
                        <tr class="border-t border-line" wire:key="supplier-{{ $supplier->id }}">
                            <td class="px-4 py-3">
                                <span class="font-medium text-ink">{{ $contact->name }}</span>
                                @if ($supplier->is_preferred)
                                    <span class="ml-1 inline-flex items-center rounded-full bg-accent-50 px-2 py-0.5 text-xs font-semibold text-accent">Preferido</span>
                                @endif
                                @if ($supplier->website)
                                    <p class="max-w-xs truncate text-xs text-mute" title="{{ $supplier->website }}">{{ $supplier->website }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3 tabular-nums">{{ $contact->phone ?? '—' }}</td>
                            <td class="px-4 py-3">{{ $contact->email ?? '—' }}</td>
                            <td class="px-4 py-3">{{ $supplier->payment_terms ?? '—' }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $supplier->lead_time_days !== null ? $supplier->lead_time_days.' '.($supplier->lead_time_days === 1 ? 'día' : 'días') : '—' }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">
                                @if ($canSeePrices)
                                    <a href="{{ route('suppliers.items', ['proveedor' => $supplier->id]) }}" class="font-medium text-accent hover:underline" wire:navigate>{{ $supplier->items_count }}</a>
                                @else
                                    {{ $supplier->items_count }}
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @if ($contact->is_active)
                                    <span class="inline-flex items-center rounded-full bg-ok-50 px-2.5 py-0.5 text-xs font-semibold text-ok">Activo</span>
                                @else
                                    <span class="inline-flex items-center rounded-full bg-line px-2.5 py-0.5 text-xs font-semibold text-ink-2">Inactivo</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                @if ($canManage)
                                    <div class="flex flex-wrap justify-end gap-1">
                                        <button type="button" class="btn-ghost text-sm" wire:click="startEdit({{ $supplier->id }})">Editar</button>
                                        <button type="button" class="btn-ghost text-sm" wire:click="toggleActive({{ $supplier->id }})" @if ($contact->is_active) wire:confirm="¿Desactivar «{{ $contact->name }}»? Dejará de aparecer en el listado, pero su historial se conserva." @endif>{{ $contact->is_active ? 'Desactivar' : 'Reactivar' }}</button>
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mb-4">{{ $suppliers->links() }}</div>
    @endif
</div>

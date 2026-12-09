<?php

use App\Enums\MedicationForm;
use App\Models\MedicationCatalogItem;
use App\Services\MedicationCatalogService;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

/*
 * Catálogo de medicamentos de la clínica (réplica funcional de DentalPin `medication_catalog`):
 * buscar, filtrar por forma y estado, crear/editar/eliminar y cargar el set inicial de 56 ítems.
 * El odontólogo solo consulta; administra quien tiene `medication_catalog.manage`.
 */
new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    #[Url(as: 'buscar', history: true)]
    public string $search = '';

    #[Url(as: 'forma', history: true)]
    public string $form = '';

    /** '' = todos, 'active' = solo activos, 'inactive' = solo inactivos. */
    #[Url(as: 'estado', history: true)]
    public string $status = '';

    /** @var array<string, mixed> */
    public array $item = [];

    public ?int $editingId = null;

    public bool $showForm = false;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('medication_catalog.view'), 403);
        $this->resetItem();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'form', 'status'], true)) {
            $this->resetPage();
        }
    }

    private function authorizeManage(): void
    {
        abort_unless(auth()->user()?->can('medication_catalog.manage'), 403);
    }

    private function resetItem(): void
    {
        $this->item = [
            'name' => '',
            'dose' => '',
            'unit' => '',
            'form' => MedicationForm::Tablet->value,
            'requires_prescription' => true,
            'is_active' => true,
        ];
    }

    public function openCreate(): void
    {
        $this->authorizeManage();
        $this->editingId = null;
        $this->resetItem();
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function startEdit(int $id): void
    {
        $this->authorizeManage();
        $med = MedicationCatalogItem::query()->findOrFail($id);
        $this->editingId = $med->id;
        $this->item = [
            'name' => $med->name,
            'dose' => (string) $med->dose,
            'unit' => (string) $med->unit,
            'form' => $med->form->value,
            'requires_prescription' => $med->requires_prescription,
            'is_active' => $med->is_active,
        ];
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function cancelForm(): void
    {
        $this->showForm = false;
        $this->editingId = null;
        $this->resetErrorBag();
        $this->resetItem();
    }

    public function save(MedicationCatalogService $catalog): void
    {
        $this->authorizeManage();
        $this->resetErrorBag();

        try {
            if ($this->editingId !== null) {
                $catalog->update(MedicationCatalogItem::query()->findOrFail($this->editingId), $this->item);
            } else {
                $catalog->create($this->item);
            }
        } catch (ValidationException $e) {
            $this->setErrorBag(collect($e->errors())->mapWithKeys(fn (array $m, string $k) => ['item.'.$k => $m])->all());

            return;
        }

        $message = $this->editingId !== null ? 'Medicamento actualizado.' : 'Medicamento añadido.';
        $this->cancelForm();
        session()->flash('status', $message);
    }

    public function delete(int $id, MedicationCatalogService $catalog): void
    {
        $this->authorizeManage();
        $med = MedicationCatalogItem::query()->findOrFail($id);
        $catalog->delete($med);

        if ($this->editingId === $id) {
            $this->cancelForm();
        }

        session()->flash('status', 'Medicamento «'.$med->name.'» eliminado. Las recetas ya hechas conservan su copia.');
    }

    public function seed(MedicationCatalogService $catalog): void
    {
        $this->authorizeManage();
        $result = $catalog->seedStarterSet();
        session()->flash('status', "Set inicial: {$result['created']} añadidos, {$result['skipped']} ya presentes.");
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->form = '';
        $this->status = '';
        $this->resetPage();
    }

    public function with(): array
    {
        $active = match ($this->status) {
            'active' => true,
            'inactive' => false,
            default => null,
        };

        return [
            'medications' => app(MedicationCatalogService::class)->list($this->search, $this->form, $active),
            'forms' => MedicationForm::cases(),
            'canManage' => (bool) auth()->user()?->can('medication_catalog.manage'),
            'hasFilters' => trim($this->search) !== '' || $this->form !== '' || $this->status !== '',
        ];
    }
}; ?>

<div>
    <x-page-header title="Medicamentos" subtitle="Vademécum de la clínica: se usa para autocompletar las recetas." :back="route('settings.index')">
        <x-slot:actions>
            @if ($canManage)
                <button type="button" class="btn-outline" wire:click="seed" data-testid="cargar-set-inicial">Cargar set inicial</button>
                <button type="button" class="btn-primary" wire:click="openCreate" data-testid="nuevo-medicamento">Añadir medicamento</button>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if (session('status'))
        <p class="mb-4 rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif

    @if ($canManage && $showForm)
        <form wire:submit="save" class="card mb-4 grid gap-3 p-4 sm:grid-cols-2 nav:grid-cols-4" aria-label="{{ $editingId !== null ? 'Editar medicamento' : 'Nuevo medicamento' }}" novalidate>
            <div class="flex flex-wrap items-center justify-between gap-2 sm:col-span-2 nav:col-span-4">
                <p class="text-sm font-semibold text-ink">{{ $editingId !== null ? 'Editar medicamento' : 'Nuevo medicamento' }}</p>
                <button type="button" class="btn-ghost text-sm" wire:click="cancelForm">Cancelar</button>
            </div>
            <div class="sm:col-span-2">
                <x-input name="item.name" label="Nombre" hint="Incluye la concentración si hay varias, p. ej. «Metronidazol 500 mg»." wire:model="item.name" />
            </div>
            <x-input name="item.dose" label="Dosis" placeholder="Ej.: 500" wire:model="item.dose" />
            <x-input name="item.unit" label="Unidad" placeholder="Ej.: mg" wire:model="item.unit" />
            <x-select name="item.form" label="Forma" wire:model="item.form" :placeholder="null">
                @foreach ($forms as $option)
                    <option value="{{ $option->value }}">{{ $option->label() }}</option>
                @endforeach
            </x-select>
            <label class="flex items-center gap-2 text-sm text-ink nav:pt-6">
                <input type="checkbox" wire:model="item.requires_prescription" class="size-4 rounded-[4px] border-line-field text-accent focus:ring-accent">
                Requiere receta
            </label>
            <label class="flex items-center gap-2 text-sm text-ink nav:pt-6">
                <input type="checkbox" wire:model="item.is_active" class="size-4 rounded-[4px] border-line-field text-accent focus:ring-accent">
                Activo
            </label>
            <div class="flex flex-col justify-end">
                <button type="submit" class="btn-primary w-full" data-testid="guardar-medicamento">{{ $editingId !== null ? 'Guardar cambios' : 'Añadir' }}</button>
            </div>
        </form>
    @endif

    <form class="card mb-4 grid gap-3 p-4 sm:grid-cols-2 nav:grid-cols-4 nav:items-end" role="search" aria-label="Filtrar medicamentos" novalidate>
        <div class="sm:col-span-2">
            <x-input name="search" label="Buscar" placeholder="Buscar por nombre…" wire:model.live.debounce.300ms="search" />
        </div>
        <x-select name="form" label="Forma" wire:model.live="form" :placeholder="null">
            <option value="">Todas las formas</option>
            @foreach ($forms as $option)
                <option value="{{ $option->value }}">{{ $option->label() }}</option>
            @endforeach
        </x-select>
        <x-select name="status" label="Estado" wire:model.live="status" :placeholder="null">
            <option value="">Todos los estados</option>
            <option value="active">Solo activos</option>
            <option value="inactive">Solo inactivos</option>
        </x-select>
        @if ($hasFilters)
            <div class="sm:col-span-2 nav:col-span-4">
                <button type="button" class="btn-ghost text-sm" wire:click="clearFilters">Limpiar filtros</button>
            </div>
        @endif
    </form>

    @if ($medications->isEmpty())
        <div class="card mb-4">
            <x-empty-state icon="ph-pill" title="No se encontraron medicamentos">
                @if ($canManage && ! $hasFilters)
                    Usa «Cargar set inicial» para traer 56 medicamentos de uso dental, o añade los tuyos.
                @else
                    Prueba con otros filtros.
                @endif
            </x-empty-state>
        </div>
    @else
        <div class="card mb-4 overflow-x-auto">
            <table class="w-full min-w-[760px] text-left text-sm">
                <caption class="sr-only">Catálogo de medicamentos</caption>
                <thead class="border-b border-line text-xs uppercase tracking-wide text-mute">
                    <tr>
                        <th scope="col" class="px-4 py-3 font-medium">Nombre</th>
                        <th scope="col" class="px-4 py-3 font-medium">Dosis</th>
                        <th scope="col" class="px-4 py-3 font-medium">Forma</th>
                        <th scope="col" class="px-4 py-3 font-medium">Requiere receta</th>
                        <th scope="col" class="px-4 py-3 font-medium">Estado</th>
                        @if ($canManage)<th scope="col" class="px-4 py-3"><span class="sr-only">Acciones</span></th>@endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($medications as $med)
                        <tr wire:key="med-{{ $med->id }}" class="border-b border-line last:border-0">
                            <td class="px-4 py-3 font-medium text-ink">{{ $med->name }}</td>
                            <td class="px-4 py-3 tabular-nums text-ink-2">{{ $med->strength() !== '' ? $med->strength() : '—' }}</td>
                            <td class="px-4 py-3 text-ink-2">{{ $med->form->label() }}</td>
                            <td class="px-4 py-3 text-ink-2">{{ $med->requires_prescription ? 'Sí' : 'No' }}</td>
                            <td class="px-4 py-3">
                                <span @class(['inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold', 'bg-ok-50 text-ok' => $med->is_active, 'bg-line text-ink-2' => ! $med->is_active])>{{ $med->is_active ? 'Activo' : 'Inactivo' }}</span>
                            </td>
                            @if ($canManage)
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    <button type="button" class="btn-ghost text-sm" wire:click="startEdit({{ $med->id }})">Editar</button>
                                    <button type="button" class="btn-ghost text-sm text-danger" wire:click="delete({{ $med->id }})"
                                            wire:confirm="¿Quitar «{{ $med->name }}» de la lista de la clínica? Las recetas ya hechas conservan su propia copia.">Eliminar</button>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mb-4">{{ $medications->links() }}</div>
    @endif
</div>

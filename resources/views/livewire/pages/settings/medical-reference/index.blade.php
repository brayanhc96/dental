<?php

use App\Models\ReferenceContraindication;
use App\Models\ReferenceDisease;
use App\Models\ReferenceInteraction;
use App\Models\ReferenceMedication;
use App\Services\MedicalReferenceService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    public const TABS = [
        'allergy' => 'Alergias',
        'medication' => 'Medicamentos',
        'disease' => 'Enfermedades',
        'surgery' => 'Cirugías',
        'interaction' => 'Interacciones',
        'contraindication' => 'Contraindicaciones',
    ];

    #[Url(as: 'lista')]
    public string $tab = 'allergy';

    public string $search = '';

    public bool $showInactive = false;

    public string $name = '';

    public ?int $renamingId = null;

    public string $renameTo = '';

    public string $medication_a_id = '';

    public string $medication_b_id = '';

    public string $disease_id = '';

    public string $medication_id = '';

    public string $risk_note = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->can(MedicalReferenceService::READ), 403);
        if (! array_key_exists($this->tab, self::TABS)) {
            $this->tab = 'allergy';
        }
    }

    public function selectTab(string $tab): void
    {
        abort_unless(array_key_exists($tab, self::TABS), 404);
        $this->tab = $tab;
        $this->reset(['search', 'name', 'renamingId', 'renameTo', 'medication_a_id', 'medication_b_id', 'disease_id', 'medication_id', 'risk_note']);
        $this->resetErrorBag();
    }

    public function add(MedicalReferenceService $svc): void
    {
        $this->authorizeWrite();
        abort_unless(array_key_exists($this->tab, MedicalReferenceService::LISTS), 404);
        $svc->create($this->tab, $this->name);
        $this->name = '';
    }

    public function startRename(int $id, string $current): void
    {
        $this->authorizeWrite();
        $this->renamingId = $id;
        $this->renameTo = $current;
        $this->resetErrorBag();
    }

    public function saveRename(MedicalReferenceService $svc): void
    {
        $this->authorizeWrite();
        $svc->rename($this->tab, (int) $this->renamingId, $this->renameTo);
        $this->reset(['renamingId', 'renameTo']);
    }

    public function toggle(int $id, bool $active, MedicalReferenceService $svc): void
    {
        $this->authorizeWrite();
        if (in_array($this->tab, ['interaction', 'contraindication'], true)) {
            $svc->updatePair($this->tab, $id, active: $active);

            return;
        }
        $svc->setActive($this->tab, $id, $active);
    }

    public function addInteraction(MedicalReferenceService $svc): void
    {
        $this->authorizeWrite();
        $this->validate(['medication_a_id' => ['required', 'integer'], 'medication_b_id' => ['required', 'integer'], 'risk_note' => ['required', 'string', 'max:2000']], [
            '*.required' => 'Este campo es obligatorio.',
        ]);
        $svc->createInteraction((int) $this->medication_a_id, (int) $this->medication_b_id, $this->risk_note);
        $this->reset(['medication_a_id', 'medication_b_id', 'risk_note']);
    }

    public function addContraindication(MedicalReferenceService $svc): void
    {
        $this->authorizeWrite();
        $this->validate(['disease_id' => ['required', 'integer'], 'medication_id' => ['required', 'integer'], 'risk_note' => ['required', 'string', 'max:2000']], [
            '*.required' => 'Este campo es obligatorio.',
        ]);
        $svc->createContraindication((int) $this->disease_id, (int) $this->medication_id, $this->risk_note);
        $this->reset(['disease_id', 'medication_id', 'risk_note']);
    }

    private function authorizeWrite(): void
    {
        abort_unless(auth()->user()?->can(MedicalReferenceService::WRITE), 403);
    }

    public function with(MedicalReferenceService $svc): array
    {
        $isList = array_key_exists($this->tab, MedicalReferenceService::LISTS);

        return [
            'tabs' => self::TABS,
            'isList' => $isList,
            'items' => $isList ? $svc->search($this->tab, $this->search, ! $this->showInactive, 500) : collect(),
            'interactions' => $this->tab === 'interaction'
                ? ReferenceInteraction::query()->with(['medicationA', 'medicationB'])->when(! $this->showInactive, fn ($q) => $q->where('is_active', true))->orderBy('id')->get()
                : collect(),
            'contraindications' => $this->tab === 'contraindication'
                ? ReferenceContraindication::query()->with(['disease', 'medication'])->when(! $this->showInactive, fn ($q) => $q->where('is_active', true))->orderBy('id')->get()
                : collect(),
            'medications' => in_array($this->tab, ['interaction', 'contraindication'], true) ? ReferenceMedication::query()->active()->orderBy('name')->get(['id', 'name']) : collect(),
            'diseases' => $this->tab === 'contraindication' ? ReferenceDisease::query()->active()->orderBy('name')->get(['id', 'name']) : collect(),
            'canWrite' => (bool) auth()->user()?->can(MedicalReferenceService::WRITE),
        ];
    }
}; ?>

<div>
    <x-page-header title="Referencias médicas" subtitle="Listas de alergias, medicamentos, enfermedades y cirugías de la clínica, con interacciones y contraindicaciones. Desactivar un elemento lo quita de futuras búsquedas sin afectar las fichas existentes." :back="route('settings.index')" />

    <ul class="mb-4 flex flex-wrap gap-2" role="tablist" aria-label="Listas">
        @foreach ($tabs as $key => $label)
            <li>
                <button type="button" role="tab" wire:click="selectTab('{{ $key }}')" aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                        @class(['rounded-full border px-3 py-1 text-sm', 'border-accent bg-accent-50 text-accent font-semibold' => $tab === $key, 'border-line text-ink-2 hover:border-accent' => $tab !== $key])
                        data-testid="tab-{{ $key }}">{{ $label }}</button>
            </li>
        @endforeach
    </ul>

    <div class="mb-4 flex flex-wrap items-end gap-3">
        @if ($isList)
            <div class="w-full sm:w-72">
                <x-input name="search" label="Buscar" wire:model.live.debounce.300ms="search" />
            </div>
        @endif
        <label class="inline-flex items-center gap-2 pb-2 text-sm text-ink">
            <input type="checkbox" wire:model.live="showInactive" class="rounded border-line-field"> Mostrar inactivos
        </label>
    </div>

    @if ($isList)
        @if ($canWrite)
            <form wire:submit="add" class="card mb-4 flex flex-wrap items-end gap-3 p-4" novalidate>
                <div class="min-w-0 flex-1">
                    <x-input name="name" label="Nuevo elemento" wire:model="name" placeholder="Nombre del nuevo elemento…" />
                </div>
                <button type="submit" class="btn-primary" data-testid="agregar-referencia">Añadir</button>
            </form>
        @endif

        <p class="mb-2 text-sm text-mute">{{ $items->count() }} {{ $items->count() === 1 ? 'elemento' : 'elementos' }}</p>
        @if ($items->isEmpty())
            <div class="card"><x-empty-state icon="ph-list-bullets" title="La lista está vacía" /></div>
        @else
            <div class="card relative overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-line text-xs uppercase tracking-wide text-mute">
                        <tr><th class="px-4 py-3 font-medium">Nombre</th><th class="px-4 py-3 font-medium">Estado</th><th class="px-4 py-3"><span class="sr-only">Acciones</span></th></tr>
                    </thead>
                    <tbody>
                        @foreach ($items as $item)
                            <tr class="border-b border-line last:border-0" wire:key="ref-{{ $tab }}-{{ $item->id }}">
                                <td class="px-4 py-3">
                                    @if ($renamingId === $item->id)
                                        <form wire:submit="saveRename" class="flex flex-wrap items-end gap-2" novalidate>
                                            <x-input name="renameTo" label="Nombre" wire:model="renameTo" />
                                            <button type="submit" class="btn-primary text-xs">Guardar</button>
                                        </form>
                                    @else
                                        <span class="text-ink">{{ $item->name }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <span @class(['text-xs font-semibold', 'text-ok' => $item->is_active, 'text-mute' => ! $item->is_active])>{{ $item->is_active ? 'Activo' : 'Inactivo' }}</span>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    @if ($canWrite)
                                        <button type="button" class="btn-ghost text-xs" wire:click="startRename({{ $item->id }}, @js($item->name))">Editar</button>
                                        @if ($item->is_active)
                                            <button type="button" class="btn-ghost text-xs" wire:click="toggle({{ $item->id }}, false)">Desactivar</button>
                                        @else
                                            <button type="button" class="btn-ghost text-xs" wire:click="toggle({{ $item->id }}, true)">Activar</button>
                                        @endif
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @else
        @if ($canWrite)
            <form wire:submit="{{ $tab === 'interaction' ? 'addInteraction' : 'addContraindication' }}" class="card mb-4 grid gap-3 p-4 sm:grid-cols-3" novalidate>
                @if ($tab === 'interaction')
                    <x-select name="medication_a_id" label="Medicamento A" wire:model="medication_a_id">
                        @foreach ($medications as $m)<option value="{{ $m->id }}">{{ $m->name }}</option>@endforeach
                    </x-select>
                    <x-select name="medication_b_id" label="Medicamento B" wire:model="medication_b_id">
                        @foreach ($medications as $m)<option value="{{ $m->id }}">{{ $m->name }}</option>@endforeach
                    </x-select>
                @else
                    <x-select name="disease_id" label="Enfermedad" wire:model="disease_id">
                        @foreach ($diseases as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach
                    </x-select>
                    <x-select name="medication_id" label="Medicamento" wire:model="medication_id">
                        @foreach ($medications as $m)<option value="{{ $m->id }}">{{ $m->name }}</option>@endforeach
                    </x-select>
                @endif
                <x-input name="risk_note" label="Riesgo" wire:model="risk_note" placeholder="Describe el riesgo…" />
                <div class="sm:col-span-3"><button type="submit" class="btn-primary" data-testid="agregar-par">Añadir</button></div>
            </form>
        @endif

        @php($pairs = $tab === 'interaction' ? $interactions : $contraindications)
        @if ($pairs->isEmpty())
            <div class="card"><x-empty-state icon="ph-warning-diamond" title="No hay combinaciones registradas" /></div>
        @else
            <div class="card relative overflow-x-auto">
                <table class="w-full min-w-[640px] text-left text-sm">
                    <thead class="border-b border-line text-xs uppercase tracking-wide text-mute">
                        <tr>
                            <th class="px-4 py-3 font-medium">{{ $tab === 'interaction' ? 'Medicamento A' : 'Enfermedad' }}</th>
                            <th class="px-4 py-3 font-medium">{{ $tab === 'interaction' ? 'Medicamento B' : 'Medicamento' }}</th>
                            <th class="px-4 py-3 font-medium">Riesgo</th>
                            <th class="px-4 py-3 font-medium">Estado</th>
                            <th class="px-4 py-3"><span class="sr-only">Acciones</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($pairs as $pair)
                            <tr class="border-b border-line align-top last:border-0" wire:key="pair-{{ $tab }}-{{ $pair->id }}">
                                <td class="px-4 py-3">{{ $tab === 'interaction' ? $pair->medicationA?->name : $pair->disease?->name }}</td>
                                <td class="px-4 py-3">{{ $tab === 'interaction' ? $pair->medicationB?->name : $pair->medication?->name }}</td>
                                <td class="px-4 py-3">{{ $pair->risk_note }}</td>
                                <td class="px-4 py-3"><span @class(['text-xs font-semibold', 'text-ok' => $pair->is_active, 'text-mute' => ! $pair->is_active])>{{ $pair->is_active ? 'Activo' : 'Inactivo' }}</span></td>
                                <td class="px-4 py-3 text-right">
                                    @if ($canWrite)
                                        <button type="button" class="btn-ghost text-xs" wire:click="toggle({{ $pair->id }}, {{ $pair->is_active ? 'false' : 'true' }})">{{ $pair->is_active ? 'Desactivar' : 'Activar' }}</button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endif
</div>

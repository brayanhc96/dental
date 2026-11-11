<?php

use App\Enums\AllergySeverity;
use App\Models\Patient;
use App\Models\PatientCondition;
use App\Services\PatientBackgroundService;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

/**
 * Antecedentes normalizados: alergias, medicación actual, enfermedades/condiciones y contactos de emergencia.
 * Se incrusta en la historia clínica (pages/patients/clinical). Lectura: clinical.view; edición: clinical.edit.
 */
new class extends Component
{
    #[Locked]
    public Patient $patient;

    #[Locked]
    public ?string $editType = null;

    #[Locked]
    public ?int $editId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(Patient $patient): void
    {
        $this->authorize('viewClinical', $patient);
        $this->patient = $patient;
    }

    public function with(): array
    {
        return [
            'allergies' => $this->patient->allergies()->orderBy('id')->get(),
            'medications' => $this->patient->medications()->orderBy('id')->get(),
            'conditions' => $this->patient->conditions()->orderBy('id')->get(),
            'contacts' => $this->patient->emergencyContacts()->orderByDesc('is_primary')->orderBy('id')->get(),
            'catalog' => PatientCondition::CATALOG,
            'canEdit' => auth()->user()?->can('editClinical', $this->patient) ?? false,
        ];
    }

    public function add(string $type): void
    {
        $this->authorize('editClinical', $this->patient);
        abort_unless(in_array($type, PatientBackgroundService::TYPES, true), 404);

        $this->resetErrorBag();
        $this->editType = $type;
        $this->editId = null;
        $this->form = match ($type) {
            'allergy' => ['agent' => '', 'severity' => AllergySeverity::Unspecified->value, 'reaction' => ''],
            'medication' => ['name' => '', 'dose' => '', 'frequency' => '', 'reason' => ''],
            'condition' => ['catalog_key' => '', 'name' => '', 'notes' => ''],
            default => ['name' => '', 'relationship' => '', 'phone' => '', 'is_primary' => false],
        };
    }

    public function edit(string $type, int $id): void
    {
        $this->authorize('editClinical', $this->patient);
        abort_unless(in_array($type, PatientBackgroundService::TYPES, true), 404);

        $row = match ($type) {
            'allergy' => $this->patient->allergies(),
            'medication' => $this->patient->medications(),
            'condition' => $this->patient->conditions(),
            default => $this->patient->emergencyContacts(),
        };
        $row = $row->findOrFail($id);

        $this->resetErrorBag();
        $this->editType = $type;
        $this->editId = $id;
        $this->form = match ($type) {
            'allergy' => ['agent' => $row->agent, 'severity' => $row->severity->value, 'reaction' => (string) $row->reaction],
            'medication' => ['name' => $row->name, 'dose' => (string) $row->dose, 'frequency' => (string) $row->frequency, 'reason' => (string) $row->reason],
            'condition' => ['catalog_key' => (string) $row->catalog_key, 'name' => $row->name, 'notes' => (string) $row->notes],
            default => ['name' => $row->name, 'relationship' => (string) $row->relationship, 'phone' => $row->phone, 'is_primary' => $row->is_primary],
        };
    }

    public function cancel(): void
    {
        $this->resetErrorBag();
        $this->reset('editType', 'editId', 'form');
    }

    public function save(PatientBackgroundService $service): void
    {
        if ($this->editType === null) {
            return;
        }

        try {
            $service->save($this->patient, $this->editType, $this->form, $this->editId);
        } catch (ValidationException $e) {
            $this->resetErrorBag();

            foreach ($e->errors() as $field => $messages) {
                $this->addError('form.'.$field, $messages[0]);
            }

            return;
        }

        $this->cancel();
    }

    public function remove(string $type, int $id, PatientBackgroundService $service): void
    {
        $service->remove($this->patient, $type, $id);

        if ($this->editType === $type && $this->editId === $id) {
            $this->cancel();
        }
    }
}; ?>

<div class="space-y-4" aria-label="Antecedentes del paciente">
    {{-- Dentro del componente para refrescarse al guardar. --}}
    <x-allergy-alert :patient="$patient->fresh()" class="!mb-0" />

    @php
        $sections = [
            'allergy' => ['title' => 'Alergias', 'rows' => $allergies, 'empty' => 'Sin alergias registradas.'],
            'medication' => ['title' => 'Medicación actual', 'rows' => $medications, 'empty' => 'Sin medicación registrada.'],
            'condition' => ['title' => 'Enfermedades y condiciones', 'rows' => $conditions, 'empty' => 'Sin condiciones registradas.'],
            'contact' => ['title' => 'Contactos de emergencia', 'rows' => $contacts, 'empty' => 'Sin contactos de emergencia.'],
        ];
    @endphp

    <div class="grid gap-4 nav:grid-cols-2">
        @foreach ($sections as $type => $section)
            <section class="card p-5" aria-labelledby="bg-{{ $type }}-title" wire:key="bg-{{ $type }}">
                <div class="mb-3 flex items-center justify-between gap-2">
                    <h2 id="bg-{{ $type }}-title" @class([
                        'text-sm font-semibold uppercase tracking-wide',
                        'text-danger' => $type === 'allergy' && $section['rows']->isNotEmpty(),
                        'text-mute' => ! ($type === 'allergy' && $section['rows']->isNotEmpty()),
                    ])>{{ $section['title'] }}</h2>
                    @if ($canEdit)
                        <button type="button" wire:click="add('{{ $type }}')" class="btn-outline text-xs">Agregar</button>
                    @endif
                </div>

                @if ($section['rows']->isEmpty())
                    <p class="text-sm text-mute">{{ $section['empty'] }}</p>
                @else
                    <ul class="divide-y divide-line">
                        @foreach ($section['rows'] as $row)
                            <li class="flex items-start justify-between gap-3 py-2 text-sm" wire:key="bg-{{ $type }}-{{ $row->id }}">
                                <div class="min-w-0">
                                    @if ($type === 'allergy')
                                        <p class="font-semibold text-ink">{{ $row->agent }}
                                            <span @class([
                                                'ml-1 rounded-full px-2 py-0.5 text-[11px] font-semibold',
                                                'bg-danger-50 text-danger' => $row->severity === \App\Enums\AllergySeverity::Severe,
                                                'border border-line text-ink-2' => $row->severity !== \App\Enums\AllergySeverity::Severe,
                                            ])>{{ $row->severity->label() }}</span>
                                        </p>
                                        @if ($row->reaction)<p class="text-xs text-mute">Reacción: {{ $row->reaction }}</p>@endif
                                    @elseif ($type === 'medication')
                                        <p class="font-semibold text-ink">{{ $row->name }}</p>
                                        <p class="text-xs text-mute">{{ collect([$row->dose, $row->frequency, $row->reason])->filter()->implode(' · ') }}</p>
                                    @elseif ($type === 'condition')
                                        <p class="font-semibold text-ink">{{ $row->name }}</p>
                                        @if ($row->notes)<p class="text-xs text-mute">{{ $row->notes }}</p>@endif
                                    @else
                                        <p class="font-semibold text-ink">{{ $row->name }}
                                            @if ($row->is_primary)<span class="ml-1 rounded-full border border-line px-2 py-0.5 text-[11px] text-ink-2">Principal</span>@endif
                                        </p>
                                        <p class="text-xs text-mute">{{ collect([$row->relationship, $row->phone])->filter()->implode(' · ') }}</p>
                                    @endif
                                </div>
                                @if ($canEdit)
                                    <div class="flex shrink-0 gap-2">
                                        <button type="button" wire:click="edit('{{ $type }}', {{ $row->id }})" class="text-xs text-ink-2 underline">Editar</button>
                                        <button type="button" wire:click="remove('{{ $type }}', {{ $row->id }})" wire:confirm="¿Quitar este registro?" class="text-xs text-danger underline">Quitar</button>
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif

                @if ($canEdit && $editType === $type)
                    <form wire:submit="save" class="mt-4 space-y-3 rounded-lg border border-line p-3">
                        @if ($type === 'allergy')
                            <div>
                                <label class="text-xs text-mute" for="bg-agent">Agente (medicamento, látex, alimento…)</label>
                                <input id="bg-agent" type="text" wire:model="form.agent" maxlength="120" class="input mt-1 w-full">
                                @error('form.agent') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="text-xs text-mute" for="bg-severity">Severidad</label>
                                <select id="bg-severity" wire:model="form.severity" class="input mt-1 w-full">
                                    @foreach (\App\Enums\AllergySeverity::cases() as $case)
                                        <option value="{{ $case->value }}">{{ $case->label() }}</option>
                                    @endforeach
                                </select>
                                @error('form.severity') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="text-xs text-mute" for="bg-reaction">Reacción</label>
                                <input id="bg-reaction" type="text" wire:model="form.reaction" maxlength="255" class="input mt-1 w-full">
                                @error('form.reaction') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                            </div>
                        @elseif ($type === 'medication')
                            <div>
                                <label class="text-xs text-mute" for="bg-med-name">Medicamento</label>
                                <input id="bg-med-name" type="text" wire:model="form.name" maxlength="255" class="input mt-1 w-full">
                                @error('form.name') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="text-xs text-mute" for="bg-med-dose">Dosis</label>
                                    <input id="bg-med-dose" type="text" wire:model="form.dose" maxlength="80" class="input mt-1 w-full">
                                    @error('form.dose') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label class="text-xs text-mute" for="bg-med-freq">Frecuencia</label>
                                    <input id="bg-med-freq" type="text" wire:model="form.frequency" maxlength="80" class="input mt-1 w-full">
                                    @error('form.frequency') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                                </div>
                            </div>
                            <div>
                                <label class="text-xs text-mute" for="bg-med-reason">Motivo</label>
                                <input id="bg-med-reason" type="text" wire:model="form.reason" maxlength="255" class="input mt-1 w-full">
                                @error('form.reason') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                            </div>
                        @elseif ($type === 'condition')
                            <div>
                                <label class="text-xs text-mute" for="bg-cond-key">Condición</label>
                                <select id="bg-cond-key" wire:model="form.catalog_key" class="input mt-1 w-full">
                                    <option value="">Otra (escribir nombre)</option>
                                    @foreach ($catalog as $key => $label)
                                        <option value="{{ $key }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                                @error('form.catalog_key') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="text-xs text-mute" for="bg-cond-name">Nombre (opcional si eliges del catálogo)</label>
                                <input id="bg-cond-name" type="text" wire:model="form.name" maxlength="150" class="input mt-1 w-full">
                                @error('form.name') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="text-xs text-mute" for="bg-cond-notes">Notas</label>
                                <input id="bg-cond-notes" type="text" wire:model="form.notes" maxlength="255" class="input mt-1 w-full">
                                @error('form.notes') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                            </div>
                        @else
                            <div>
                                <label class="text-xs text-mute" for="bg-ct-name">Nombre</label>
                                <input id="bg-ct-name" type="text" wire:model="form.name" maxlength="150" class="input mt-1 w-full">
                                @error('form.name') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="text-xs text-mute" for="bg-ct-rel">Parentesco</label>
                                    <input id="bg-ct-rel" type="text" wire:model="form.relationship" maxlength="40" class="input mt-1 w-full">
                                    @error('form.relationship') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label class="text-xs text-mute" for="bg-ct-phone">Teléfono</label>
                                    <input id="bg-ct-phone" type="tel" wire:model="form.phone" maxlength="20" class="input mt-1 w-full">
                                    @error('form.phone') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                                </div>
                            </div>
                            <label class="flex items-center gap-2 text-sm text-ink">
                                <input type="checkbox" wire:model="form.is_primary"> Contacto principal
                            </label>
                        @endif

                        <div class="flex gap-2">
                            <button type="submit" class="btn-primary text-sm">Guardar</button>
                            <button type="button" wire:click="cancel" class="btn-outline text-sm">Cancelar</button>
                        </div>
                    </form>
                @endif
            </section>
        @endforeach
    </div>
</div>

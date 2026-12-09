<?php

use App\Enums\PatientRelationshipType;
use App\Models\Patient;
use App\Services\PatientRelationshipsService;
use Illuminate\Support\Facades\Schema;
use Livewire\Volt\Component;

new class extends Component
{
    public int $patientId;

    public bool $isEditing = false;

    public string $patientSearch = '';

    public ?int $relatedPatientId = null;

    public string $relationshipType = 'other';

    public string $notes = '';

    public function mount(int $patientId): void
    {
        $this->patientId = $patientId;
    }

    private function patient(): Patient
    {
        $patient = Patient::query()->findOrFail($this->patientId);
        $this->authorize('view', $patient);
        abort_unless(auth()->user()?->can(PatientRelationshipsService::READ), 403);

        return $patient;
    }

    private function canWrite(): bool
    {
        return (bool) auth()->user()?->can(PatientRelationshipsService::WRITE);
    }

    public function add(PatientRelationshipsService $svc): void
    {
        abort_unless($this->canWrite(), 403);
        if ($this->relatedPatientId === null) {
            return;
        }
        $svc->create($this->patient(), [
            'related_patient_id' => $this->relatedPatientId,
            'relationship_type' => $this->relationshipType,
            'notes' => $this->notes === '' ? null : $this->notes,
        ]);
        $this->relatedPatientId = null;
        $this->relationshipType = PatientRelationshipType::Other->value;
        $this->notes = '';
        $this->patientSearch = '';
        $this->isEditing = false;
    }

    public function remove(int $relationshipId, PatientRelationshipsService $svc): void
    {
        abort_unless($this->canWrite(), 403);
        $rel = $svc->findForPatient($this->patient(), $relationshipId);
        if ($rel !== null) {
            $svc->delete($rel);
        }
    }

    public function with(PatientRelationshipsService $svc): array
    {
        if (! Schema::hasTable('patient_relationships')) {
            return ['visible' => false];
        }

        if (! auth()->user()?->can(PatientRelationshipsService::READ)) {
            return ['visible' => false];
        }

        $patient = $this->patient();
        $relationships = $svc->listForPatient($patient);
        $searchResults = collect();
        if (mb_strlen(trim($this->patientSearch)) >= 2) {
            $searchResults = Patient::query()
                ->search($this->patientSearch)
                ->whereKeyNot($patient->id)
                ->orderBy('paternal_surname')
                ->limit(10)
                ->get();
        }

        return [
            'visible' => true,
            'relationships' => $relationships,
            'searchResults' => $searchResults,
            'types' => PatientRelationshipType::cases(),
            'canWrite' => $this->canWrite(),
        ];
    }
}; ?>

@if ($visible)
    <section class="card p-5" aria-labelledby="patient-relationships-title">
        <div class="mb-3 flex items-center gap-2">
            <h2 id="patient-relationships-title" class="text-sm font-semibold uppercase tracking-wide text-mute">Familia</h2>
            @if ($canWrite)
                <button type="button" wire:click="$toggle('isEditing')" class="btn-outline ms-auto text-xs" aria-label="Añadir vínculo">+</button>
            @endif
        </div>

        @if ($relationships === [] && ! $isEditing)
            <p class="text-sm text-mute">Sin vínculos familiares registrados.</p>
        @else
            <ul class="space-y-2 text-sm">
                @foreach (array_slice($relationships, 0, 3) as $rel)
                    <li wire:key="rel-{{ $rel['id'] }}" class="flex flex-wrap items-center justify-between gap-2">
                        <span class="text-ink">
                            <a href="{{ route('patients.show', $rel['related_patient_id']) }}" wire:navigate class="font-medium text-accent hover:underline">{{ $rel['related_patient_name'] }}</a>
                            <span class="text-mute"> · {{ $rel['relationship_label'] }}</span>
                        </span>
                        @if ($canWrite)
                            <button type="button" wire:click="remove({{ $rel['id'] }})" wire:confirm="¿Quitar este vínculo?" class="btn-outline text-xs">Quitar</button>
                        @endif
                    </li>
                @endforeach
                @if (count($relationships) > 3)
                    <li class="text-xs text-mute">+ {{ count($relationships) - 3 }} más</li>
                @endif
            </ul>
        @endif

        @if ($isEditing && $canWrite)
            <div class="mt-3 space-y-2 border-t border-line pt-3">
                <x-input name="patientSearch" label="Buscar paciente para vincular" wire:model.live.debounce.300ms="patientSearch" placeholder="Nombre, DNI o celular" />
                @if ($searchResults->isNotEmpty())
                    <ul class="max-h-40 overflow-y-auto rounded-lg border border-line text-sm">
                        @foreach ($searchResults as $hit)
                            <li wire:key="hit-{{ $hit->id }}">
                                <button type="button" wire:click="$set('relatedPatientId', {{ $hit->id }})" @class(['w-full px-3 py-2 text-left hover:bg-surface-2', 'bg-surface-2' => $relatedPatientId === $hit->id])>
                                    {{ $hit->full_name }}
                                </button>
                            </li>
                        @endforeach
                    </ul>
                @endif
                <label class="block text-sm">
                    <span class="mb-1 block text-mute">Tipo de vínculo</span>
                    <select wire:model="relationshipType" class="w-full rounded-lg border border-line bg-surface px-3 py-2 text-sm">
                        @foreach ($types as $type)
                            <option value="{{ $type->value }}">{{ $type->label() }}</option>
                        @endforeach
                    </select>
                </label>
                <button type="button" wire:click="add" class="btn-primary text-sm" @disabled($relatedPatientId === null)>Añadir vínculo</button>
            </div>
        @endif
    </section>
@endif
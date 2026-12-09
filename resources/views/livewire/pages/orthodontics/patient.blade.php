<?php

use App\Enums\OrthoApplianceType;
use App\Models\Patient;
use App\Services\OrthodonticsService;
use App\Support\ClinicClock;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Volt\Component;

/*
 * Ortodoncia del paciente (réplica DentalPin `OrthodonticsView`): casos del paciente (puede haber varios),
 * alta de caso nuevo y ficha del caso elegido.
 */
new #[Layout('layouts.app')] class extends Component
{
    public Patient $patient;

    public ?int $selectedId = null;

    public bool $showNew = false;

    /** @var array<string, string> */
    public array $form = [];

    public function mount(Patient $patient): void
    {
        $this->authorize('view', $patient);
        $this->patient = $patient;
        $this->resetForm();
    }

    public function openNew(): void
    {
        abort_unless(auth()->user()?->can('orthodontics.cases.write'), 403);

        $this->resetErrorBag();
        $this->resetForm();
        $this->showNew = true;
    }

    public function setAppliance(string $value): void
    {
        $this->form['appliance_type'] = OrthoApplianceType::tryFrom($value)?->value ?? OrthoApplianceType::BracketsMetal->value;
    }

    public function createCase(OrthodonticsService $service): void
    {
        abort_unless(auth()->user()?->can('orthodontics.cases.write'), 403);

        $data = $this->form;
        if (! auth()->user()?->can('clinical.view')) {
            unset($data['diagnosis_notes']);
        }

        try {
            $case = $service->createCase($this->patient, $data, auth()->id());
        } catch (ValidationException $e) {
            $this->setErrorBag(collect($e->errors())->mapWithKeys(fn (array $m, string $k) => ['form.'.$k => $m])->all());

            return;
        }

        $this->selectedId = $case->id;
        $this->showNew = false;
        $this->resetForm();
        session()->flash('status', 'Caso de ortodoncia abierto.');
    }

    #[On('ortho-case-updated')]
    public function refreshCases(): void
    {
        // Se recalcula en with().
    }

    private function resetForm(): void
    {
        $this->form = [
            'appliance_type' => OrthoApplianceType::BracketsMetal->value,
            'start_date' => ClinicClock::today()->toDateString(),
            'professional_id' => '',
            'estimated_months' => '',
            'diagnosis_notes' => '',
        ];
    }

    public function with(OrthodonticsService $service): array
    {
        $cases = $service->cases($this->patient->id);
        if ($this->selectedId === null || ! $cases->contains('id', $this->selectedId)) {
            $this->selectedId = $cases->first()?->id;
        }

        return [
            'cases' => $cases,
            'canWrite' => (bool) auth()->user()?->can('orthodontics.cases.write'),
            'clinical' => (bool) auth()->user()?->can('clinical.view'),
            'appliances' => OrthoApplianceType::cases(),
            'professionals' => $this->showNew ? $service->professionals() : collect(),
        ];
    }
}; ?>

<div>
    <x-page-header title="Ortodoncia" :subtitle="$patient->full_name.' · '.$patient->clinical_record_number" :back="route('patients.show', $patient)">
        @if ($canWrite)
            <x-slot:actions>
                <button type="button" class="btn-primary" wire:click="openNew" data-testid="ortho-nuevo-caso">
                    <i class="ph-duotone ph-plus" aria-hidden="true"></i> Nuevo caso de ortodoncia
                </button>
            </x-slot:actions>
        @endif
    </x-page-header>

    @if (session('status'))
        <p class="mb-4 rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif

    @if ($showNew && $canWrite)
        <form wire:submit="createCase" class="card mb-4 grid gap-3 p-4 sm:grid-cols-2" aria-label="Nuevo caso de ortodoncia" novalidate>
            <p class="text-sm font-semibold text-ink sm:col-span-2">Nuevo caso de ortodoncia</p>
            <fieldset class="sm:col-span-2">
                <legend class="field-label">Aparato</legend>
                <div class="mt-1 flex flex-wrap gap-1">
                    @foreach ($appliances as $a)
                        @php($on = $form['appliance_type'] === $a->value)
                        <button type="button" wire:click="setAppliance('{{ $a->value }}')" aria-pressed="{{ $on ? 'true' : 'false' }}"
                                @class(['rounded-full border px-3 py-1 text-xs', 'border-accent bg-accent text-white' => $on, 'border-line bg-card text-ink hover:bg-accent-50' => ! $on])>{{ $a->label() }}</button>
                    @endforeach
                </div>
                <x-field-error name="form.appliance_type" id="form-appliance-error" />
            </fieldset>
            <x-input name="form.start_date" type="date" label="Fecha de inicio" wire:model="form.start_date" />
            <x-select name="form.professional_id" label="Ortodoncista" placeholder="Sin asignar" wire:model="form.professional_id">
                @foreach ($professionals as $pro)
                    <option value="{{ $pro->id }}">{{ $pro->name }}</option>
                @endforeach
            </x-select>
            <x-input name="form.estimated_months" type="number" min="1" max="120" label="Meses estimados" hint="Opcional." wire:model="form.estimated_months" />
            @if ($clinical)
                <div class="sm:col-span-2"><x-textarea name="form.diagnosis_notes" label="Diagnóstico / objetivos" maxlength="5000" wire:model="form.diagnosis_notes" /></div>
            @endif
            <div class="flex gap-2 sm:col-span-2">
                <button type="submit" class="btn-primary" data-testid="ortho-abrir-caso">Abrir caso</button>
                <button type="button" class="btn-outline" wire:click="$set('showNew', false)">Cerrar</button>
            </div>
        </form>
    @endif

    @if ($cases->count() > 1)
        <div class="mb-4 max-w-sm">
            <x-select name="selectedId" label="Caso" :placeholder="null" wire:model.live="selectedId">
                @foreach ($cases as $c)
                    <option value="{{ $c->id }}">{{ $c->appliance_type->label() }} · {{ $c->start_date->format('d/m/Y') }} · {{ $c->status->label() }}</option>
                @endforeach
            </x-select>
        </div>
    @endif

    @if ($selectedId)
        <livewire:orthodontics.case-sheet :case-id="$selectedId" :key="'ortho-sheet-'.$selectedId" />
    @else
        <div class="card"><x-empty-state icon="ph-smiley" title="Sin caso de ortodoncia." /></div>
    @endif
</div>

<?php

use App\Models\Patient;
use App\Services\PatientClinicalService;
use App\Support\PatientsClinical\ClinicalCatalog;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

/*
 * Antecedentes del paciente (réplica funcional de DentalPin `patients_clinical`): alertas calculadas,
 * alergias, medicación actual, enfermedades sistémicas, cirugías, contexto médico y contacto de emergencia.
 * «Quitar» archiva (nunca borra). Los datos clínicos no viajan en propiedades públicas: se leen en with()
 * solo con patients_clinical.medical.read; el contacto de emergencia solo con emergency.read.
 */
new #[Layout('layouts.app')] class extends Component
{
    public Patient $patient;

    /** allergy | medication | disease | surgery | context | emergency (null = sin formulario abierto). */
    public ?string $editing = null;

    public ?int $editingId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(Patient $patient): void
    {
        $this->authorize('view', $patient);
        abort_unless($this->can(PatientClinicalService::MEDICAL_READ) || $this->can(PatientClinicalService::EMERGENCY_READ), 403);
        $this->patient = $patient;
    }

    private function can(string $permission): bool
    {
        return (bool) auth()->user()?->can($permission);
    }

    private function service(): PatientClinicalService
    {
        return app(PatientClinicalService::class);
    }

    private function requireWrite(string $kind): void
    {
        $permission = $kind === 'emergency' ? PatientClinicalService::EMERGENCY_WRITE : PatientClinicalService::MEDICAL_WRITE;
        abort_unless($this->can($permission), 403);
    }

    public function startEntry(string $kind, ?int $id = null): void
    {
        abort_unless(array_key_exists($kind, PatientClinicalService::ENTRIES), 404);
        $this->requireWrite($kind);
        $this->resetValidation();

        $this->form = match ($kind) {
            'allergy' => ['name' => '', 'type' => '', 'severity' => 'medium', 'reaction' => '', 'notes' => ''],
            'medication' => ['name' => '', 'dosage' => '', 'frequency' => '', 'start_date' => '', 'notes' => ''],
            'disease' => ['name' => '', 'type' => '', 'diagnosis_date' => '', 'is_controlled' => true, 'is_critical' => false, 'medications' => '', 'notes' => '', 'legacy_code' => ''],
            'surgery' => ['procedure' => '', 'surgery_date' => '', 'complications' => '', 'notes' => ''],
        };

        if ($id !== null) {
            $class = PatientClinicalService::ENTRIES[$kind];
            $row = $class::query()->active()->where('patient_id', $this->patient->id)->findOrFail($id);
            foreach (array_keys($this->form) as $field) {
                $value = $row->getAttribute($field);
                $this->form[$field] = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : ($value ?? (is_bool($this->form[$field]) ? false : ''));
            }
        }

        $this->editing = $kind;
        $this->editingId = $id;
    }

    /** Atajo «condición frecuente»: rellena una enfermedad con la lista de la anamnesis (mantiene el banner de riesgo). */
    public function pickCondition(string $code): void
    {
        $this->requireWrite('disease');
        $known = ClinicalCatalog::LEGACY_CONDITIONS[$code] ?? null;
        abort_if($known === null || $this->editing !== 'disease' || $this->editingId !== null, 404);

        $this->form['name'] = $known['name'];
        $this->form['type'] = $known['type'];
        $this->form['is_critical'] = $known['critical'];
        $this->form['legacy_code'] = $code;
    }

    public function saveEntry(): void
    {
        $kind = (string) $this->editing;
        abort_unless(array_key_exists($kind, PatientClinicalService::ENTRIES), 404);
        $this->requireWrite($kind);

        $this->withFormErrors(fn () => $this->service()->saveEntry($this->patient, $kind, $this->form, $this->editingId));

        session()->flash('status', $this->editingId !== null ? 'Cambios guardados.' : 'Antecedente añadido.');
        $this->closeForm();
    }

    public function archiveEntry(string $kind, int $id): void
    {
        abort_unless(array_key_exists($kind, PatientClinicalService::ENTRIES), 404);
        $this->requireWrite($kind);
        $this->service()->archiveEntry($this->patient, $kind, $id);

        if ($this->editing === $kind && $this->editingId === $id) {
            $this->closeForm();
        }

        session()->flash('status', 'Antecedente quitado. Queda archivado en el historial.');
    }

    public function editContext(): void
    {
        $this->requireWrite('context');
        $this->resetValidation();
        $history = $this->service()->history($this->patient)['context'];

        $this->form = [
            'is_pregnant' => $history?->is_pregnant,
            'pregnancy_week' => $history?->pregnancy_week ?? '',
            'is_lactating' => $history?->is_lactating,
            'takes_anticoagulants' => $history?->takes_anticoagulants,
            'anticoagulant_medication' => $history?->anticoagulant_medication ?? '',
            'inr_value' => $history?->inr_value ?? '',
            'last_inr_date' => $history?->last_inr_date?->format('Y-m-d') ?? '',
            'smoker' => $history?->smoker,
            'smoking_frequency' => $history?->smoking_frequency ?? '',
            'alcohol_consumption' => $history?->alcohol_consumption ?? '',
            'bruxism' => $history?->bruxism,
            'anesthesia_reaction' => $history?->anesthesia_reaction,
            'anesthesia_reaction_details' => $history?->anesthesia_reaction_details ?? '',
        ];
        $this->editing = 'context';
        $this->editingId = null;
    }

    public function saveContext(): void
    {
        abort_unless($this->editing === 'context', 404);
        $this->requireWrite('context');
        $this->withFormErrors(fn () => $this->service()->updateContext($this->patient, $this->form));

        session()->flash('status', 'Contexto médico guardado.');
        $this->closeForm();
    }

    public function editEmergency(): void
    {
        $this->requireWrite('emergency');
        $this->resetValidation();
        $contact = $this->service()->emergencyContact($this->patient);

        $this->form = [
            'name' => $contact?->name ?? '',
            'relationship' => $contact?->relationship ?? '',
            'phone' => $contact?->phone ?? '',
            'email' => $contact?->email ?? '',
            'is_legal_guardian' => (bool) $contact?->is_legal_guardian,
        ];
        $this->editing = 'emergency';
        $this->editingId = null;
    }

    public function saveEmergency(): void
    {
        abort_unless($this->editing === 'emergency', 404);
        $this->requireWrite('emergency');
        $this->withFormErrors(fn () => $this->service()->saveEmergencyContact($this->patient, $this->form));

        session()->flash('status', 'Contacto de emergencia guardado.');
        $this->closeForm();
    }

    public function archiveEmergency(): void
    {
        $this->requireWrite('emergency');
        $this->service()->archiveEmergencyContact($this->patient);
        $this->closeForm();
        session()->flash('status', 'Contacto de emergencia quitado. Queda archivado en el historial.');
    }

    public function closeForm(): void
    {
        $this->editing = null;
        $this->editingId = null;
        $this->form = [];
        $this->resetValidation();
    }

    private function withFormErrors(callable $callback): void
    {
        try {
            $callback();
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($messages, $key) => ['form.'.$key => $messages])->all());
        }
    }

    public function with(): array
    {
        $canMedical = $this->can(PatientClinicalService::MEDICAL_READ);
        $canEmergency = $this->can(PatientClinicalService::EMERGENCY_READ);
        $history = $canMedical ? $this->service()->history($this->patient) : null;

        return [
            'canMedical' => $canMedical,
            'canMedicalWrite' => $this->can(PatientClinicalService::MEDICAL_WRITE),
            'canEmergency' => $canEmergency,
            'canEmergencyWrite' => $this->can(PatientClinicalService::EMERGENCY_WRITE),
            'history' => $history,
            'alerts' => $history !== null ? $this->service()->alerts($this->patient, $history) : [],
            'contact' => $canEmergency ? $this->service()->emergencyContact($this->patient) : null,
        ];
    }
}; ?>

@php
    $sev = ClinicalCatalog::SEVERITIES;
    $sevClass = fn (?string $s) => match ($s) {
        'critical' => 'border-danger bg-danger-50 text-danger',
        'high' => 'border-warn bg-warn-50 text-ink',
        'medium' => 'border-info bg-info-50 text-info',
        default => 'border-line text-ink-2',
    };
    $date = fn ($d) => $d?->format('d/m/Y');
    $yn = fn (?bool $v, string $yes = 'Sí') => $v === null ? 'Sin dato' : ($v ? $yes : 'No');
    $titles = ['allergy' => 'alergia', 'medication' => 'medicamento', 'disease' => 'enfermedad', 'surgery' => 'cirugía'];
@endphp

<div>
    <x-page-header title="Antecedentes" :subtitle="$patient->full_name.' · '.$patient->clinical_record_number" :back="route('patients.show', $patient)" />

    @if (session('status'))
        <p class="mb-4 rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif

    @if ($canMedical && $alerts !== [])
        @php $critical = collect($alerts)->contains(fn ($a) => in_array($a['severity'], ['critical', 'high'], true)); @endphp
        <section @class(['mb-4 rounded-lg border px-4 py-3 text-sm', 'border-danger bg-danger-50' => $critical, 'border-warn bg-warn-50' => ! $critical]) role="note" aria-label="Alertas médicas" data-testid="alertas-medicas">
            <p @class(['font-semibold', 'text-danger' => $critical, 'text-warn' => ! $critical])><i class="ph ph-warning" aria-hidden="true"></i> Alertas médicas</p>
            <ul class="mt-2 flex flex-wrap gap-2">
                @foreach ($alerts as $alert)
                    <li class="rounded-full border px-3 py-1 text-xs {{ $sevClass($alert['severity']) }}" title="{{ $alert['details'] }}">
                        {{ $alert['title'] }}@if ($alert['details']) <span class="text-ink-2">· {{ $alert['details'] }}</span>@endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- Formulario de alta/edición de una fila de las listas. --}}
    @if (in_array($editing, ['allergy', 'medication', 'disease', 'surgery'], true))
        <form wire:submit="saveEntry" class="card mb-4 grid gap-3 p-4 sm:grid-cols-2 nav:grid-cols-4" aria-label="{{ $editingId ? 'Editar' : 'Añadir' }} {{ $titles[$editing] }}" novalidate>
            <div class="flex flex-wrap items-center justify-between gap-2 sm:col-span-2 nav:col-span-4">
                <p class="text-sm font-semibold text-ink">{{ $editingId ? 'Editar' : 'Añadir' }} {{ $titles[$editing] }}</p>
                <button type="button" class="btn-ghost text-sm" wire:click="closeForm">Cancelar</button>
            </div>

            @if ($editing === 'allergy')
                <div class="sm:col-span-2"><x-input name="form.name" label="Alergia a" placeholder="Ej.: penicilina, látex" wire:model="form.name" /></div>
                <x-select name="form.type" label="Tipo" wire:model="form.type" placeholder="Sin indicar">
                    @foreach (ClinicalCatalog::ALLERGY_TYPES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                </x-select>
                <x-select name="form.severity" label="Gravedad" wire:model="form.severity" :placeholder="null">
                    @foreach ($sev as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                </x-select>
                <div class="sm:col-span-2"><x-input name="form.reaction" label="Reacción" placeholder="Ej.: urticaria, anafilaxia" wire:model="form.reaction" /></div>
                <div class="sm:col-span-2"><x-textarea name="form.notes" label="Notas" rows="2" hint="Opcional." wire:model="form.notes" /></div>
            @elseif ($editing === 'medication')
                <div class="sm:col-span-2"><x-input name="form.name" label="Medicamento" wire:model="form.name" /></div>
                <x-input name="form.dosage" label="Dosis" placeholder="Ej.: 50 mg" wire:model="form.dosage" />
                <x-input name="form.frequency" label="Frecuencia" placeholder="Ej.: cada 12 horas" wire:model="form.frequency" />
                <x-input name="form.start_date" label="Desde" type="date" wire:model="form.start_date" />
                <div class="sm:col-span-2 nav:col-span-3"><x-textarea name="form.notes" label="Notas" rows="2" hint="Opcional." wire:model="form.notes" /></div>
            @elseif ($editing === 'disease')
                @if (! $editingId)
                    <div class="sm:col-span-2 nav:col-span-4">
                        <span class="field-label">Condiciones frecuentes</span>
                        <div class="flex flex-wrap gap-2">
                            @foreach (ClinicalCatalog::LEGACY_CONDITIONS as $code => $condition)
                                <button type="button" wire:key="cond-{{ $code }}" @class(['rounded-full border px-3 py-1 text-xs', 'border-accent text-ink' => ($form['legacy_code'] ?? '') === $code, 'border-line text-ink-2 hover:border-accent' => ($form['legacy_code'] ?? '') !== $code]) wire:click="pickCondition('{{ $code }}')">{{ $condition['name'] }}</button>
                            @endforeach
                        </div>
                    </div>
                @endif
                <div class="sm:col-span-2"><x-input name="form.name" label="Enfermedad o condición" wire:model="form.name" /></div>
                <x-select name="form.type" label="Tipo" wire:model="form.type" placeholder="Sin indicar">
                    @foreach (ClinicalCatalog::DISEASE_TYPES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                </x-select>
                <x-input name="form.diagnosis_date" label="Diagnóstico" type="date" wire:model="form.diagnosis_date" />
                <label class="flex items-center gap-2 text-sm text-ink"><input type="checkbox" wire:model="form.is_controlled" class="size-4 accent-accent"> Controlada</label>
                <label class="flex items-center gap-2 text-sm text-ink"><input type="checkbox" wire:model="form.is_critical" class="size-4 accent-accent"> Crítica (genera alerta)</label>
                <div class="sm:col-span-2"><x-input name="form.medications" label="Tratamiento que recibe" wire:model="form.medications" /></div>
                <div class="sm:col-span-2 nav:col-span-4"><x-textarea name="form.notes" label="Notas" rows="2" hint="Opcional." wire:model="form.notes" /></div>
            @elseif ($editing === 'surgery')
                <div class="sm:col-span-2 nav:col-span-3"><x-input name="form.procedure" label="Cirugía o procedimiento" wire:model="form.procedure" /></div>
                <x-input name="form.surgery_date" label="Fecha" type="date" wire:model="form.surgery_date" />
                <div class="sm:col-span-2"><x-textarea name="form.complications" label="Complicaciones" rows="2" hint="Opcional." wire:model="form.complications" /></div>
                <div class="sm:col-span-2"><x-textarea name="form.notes" label="Notas" rows="2" hint="Opcional." wire:model="form.notes" /></div>
            @endif

            <div class="flex justify-end sm:col-span-2 nav:col-span-4">
                <button type="submit" class="btn-primary" data-testid="guardar-antecedente">{{ $editingId ? 'Guardar cambios' : 'Añadir' }}</button>
            </div>
        </form>
    @endif

    <div class="grid gap-4 nav:grid-cols-2">
        @if ($canMedical)
            @php
                $lists = [
                    'allergy' => ['Alergias', $history['allergies'], 'Sin alergias registradas.'],
                    'medication' => ['Medicación actual', $history['medications'], 'No toma medicación registrada.'],
                    'disease' => ['Enfermedades sistémicas', $history['diseases'], 'Sin enfermedades registradas.'],
                    'surgery' => ['Cirugías previas', $history['surgeries'], 'Sin cirugías registradas.'],
                ];
            @endphp
            @foreach ($lists as $kind => [$title, $rows, $empty])
                <section class="card p-5" aria-labelledby="sec-{{ $kind }}" data-testid="lista-{{ $kind }}">
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <h2 id="sec-{{ $kind }}" class="text-sm font-semibold uppercase tracking-wide text-mute">{{ $title }}</h2>
                        @if ($canMedicalWrite)
                            <button type="button" class="btn-outline text-sm" wire:click="startEntry('{{ $kind }}')" data-testid="nuevo-{{ $kind }}">Añadir</button>
                        @endif
                    </div>
                    @forelse ($rows as $row)
                        <div wire:key="{{ $kind }}-{{ $row->id }}" class="flex flex-wrap items-start justify-between gap-2 border-t border-line py-2 first:border-t-0">
                            <div class="min-w-0 text-sm">
                                @if ($kind === 'allergy')
                                    <p class="font-medium text-ink">{{ $row->name }}
                                        <span class="ml-1 rounded-full border px-2 py-0.5 text-xs {{ $sevClass($row->severity) }}">{{ $sev[$row->severity] ?? $row->severity }}</span>
                                    </p>
                                    <p class="text-mute">{{ collect([ClinicalCatalog::label(ClinicalCatalog::ALLERGY_TYPES, $row->type), $row->reaction])->filter()->implode(' · ') }}</p>
                                @elseif ($kind === 'medication')
                                    <p class="font-medium text-ink">{{ $row->name }}</p>
                                    <p class="text-mute">{{ collect([$row->dosage, $row->frequency, $row->start_date ? 'desde '.$date($row->start_date) : null])->filter()->implode(' · ') }}</p>
                                @elseif ($kind === 'disease')
                                    <p class="font-medium text-ink">{{ $row->name }}
                                        @if ($row->is_critical)<span class="ml-1 rounded-full border border-danger bg-danger-50 px-2 py-0.5 text-xs text-danger">Crítica</span>@endif
                                        @if ($row->legacy_code && $row->legacy_code !== ClinicalCatalog::LEGACY_OTHER)<span class="ml-1 rounded-full border border-line px-2 py-0.5 text-xs text-ink-2" title="Condición de la lista de la anamnesis">De la lista</span>@endif
                                    </p>
                                    <p class="text-mute">{{ collect([ClinicalCatalog::label(ClinicalCatalog::DISEASE_TYPES, $row->type), $row->is_controlled ? 'Controlada' : 'No controlada', $row->diagnosis_date ? 'dx '.$date($row->diagnosis_date) : null, $row->medications])->filter()->implode(' · ') }}</p>
                                @else
                                    <p class="font-medium text-ink">{{ $row->procedure }}</p>
                                    <p class="text-mute">{{ collect([$date($row->surgery_date), $row->complications ? 'Complicaciones: '.$row->complications : null])->filter()->implode(' · ') }}</p>
                                @endif
                                @if ($row->notes)<p class="mt-0.5 whitespace-pre-line text-xs text-ink-2">{{ $row->notes }}</p>@endif
                            </div>
                            @if ($canMedicalWrite)
                                <div class="flex gap-1">
                                    <button type="button" class="btn-ghost text-sm" wire:click="startEntry('{{ $kind }}', {{ $row->id }})">Editar</button>
                                    <button type="button" class="btn-ghost text-sm text-danger" wire:click="archiveEntry('{{ $kind }}', {{ $row->id }})" wire:confirm="¿Quitar este antecedente? Quedará archivado en el historial.">Quitar</button>
                                </div>
                            @endif
                        </div>
                    @empty
                        <p class="text-sm text-mute">{{ $empty }}</p>
                    @endforelse
                </section>
            @endforeach

            @php $ctx = $history['context']; @endphp
            <section class="card p-5" aria-labelledby="sec-context" data-testid="contexto-medico">
                <div class="mb-3 flex items-center justify-between gap-2">
                    <h2 id="sec-context" class="text-sm font-semibold uppercase tracking-wide text-mute">Contexto médico</h2>
                    @if ($canMedicalWrite && $editing !== 'context')
                        <button type="button" class="btn-outline text-sm" wire:click="editContext" data-testid="editar-contexto">Editar</button>
                    @endif
                </div>
                @if ($editing === 'context')
                    <form wire:submit="saveContext" class="grid gap-3 sm:grid-cols-2" novalidate aria-label="Editar contexto médico">
                        <label class="flex items-center gap-2 text-sm text-ink"><input type="checkbox" wire:model.live="form.is_pregnant" class="size-4 accent-accent"> Embarazo</label>
                        @if ($form['is_pregnant'] ?? false)
                            <x-input name="form.pregnancy_week" label="Semanas de gestación" type="number" min="1" max="42" wire:model="form.pregnancy_week" />
                        @else <span class="hidden sm:block"></span> @endif
                        <label class="flex items-center gap-2 text-sm text-ink sm:col-span-2"><input type="checkbox" wire:model="form.is_lactating" class="size-4 accent-accent"> Lactancia</label>
                        <label class="flex items-center gap-2 text-sm text-ink sm:col-span-2"><input type="checkbox" wire:model.live="form.takes_anticoagulants" class="size-4 accent-accent"> Toma anticoagulantes</label>
                        @if ($form['takes_anticoagulants'] ?? false)
                            <x-input name="form.anticoagulant_medication" label="Anticoagulante" placeholder="Ej.: warfarina" wire:model="form.anticoagulant_medication" />
                            <x-input name="form.inr_value" label="Último INR" type="number" step="0.01" min="0" max="20" wire:model="form.inr_value" />
                            <x-input name="form.last_inr_date" label="Fecha del INR" type="date" wire:model="form.last_inr_date" />
                            <span class="hidden sm:block"></span>
                        @endif
                        <label class="flex items-center gap-2 text-sm text-ink"><input type="checkbox" wire:model.live="form.smoker" class="size-4 accent-accent"> Fuma</label>
                        @if ($form['smoker'] ?? false)
                            <x-input name="form.smoking_frequency" label="¿Cuánto fuma?" placeholder="Ej.: 5 cigarrillos al día" wire:model="form.smoking_frequency" />
                        @else <span class="hidden sm:block"></span> @endif
                        <x-select name="form.alcohol_consumption" label="Consumo de alcohol" wire:model="form.alcohol_consumption" placeholder="Sin indicar">
                            @foreach (ClinicalCatalog::ALCOHOL as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                        </x-select>
                        <label class="flex items-center gap-2 text-sm text-ink"><input type="checkbox" wire:model="form.bruxism" class="size-4 accent-accent"> Bruxismo</label>
                        <label class="flex items-center gap-2 text-sm text-ink sm:col-span-2"><input type="checkbox" wire:model.live="form.anesthesia_reaction" class="size-4 accent-accent"> Reacción adversa a la anestesia</label>
                        @if ($form['anesthesia_reaction'] ?? false)
                            <div class="sm:col-span-2"><x-textarea name="form.anesthesia_reaction_details" label="¿Qué reacción tuvo?" rows="2" wire:model="form.anesthesia_reaction_details" /></div>
                        @endif
                        <div class="flex justify-end gap-2 sm:col-span-2">
                            <button type="button" class="btn-ghost text-sm" wire:click="closeForm">Cancelar</button>
                            <button type="submit" class="btn-primary" data-testid="guardar-contexto">Guardar</button>
                        </div>
                    </form>
                @else
                    <dl class="grid gap-2 text-sm sm:grid-cols-2">
                        <div><dt class="text-mute">Embarazo</dt><dd class="text-ink">{{ $yn($ctx?->is_pregnant, 'Sí'.($ctx?->pregnancy_week ? ' ('.$ctx->pregnancy_week.' semanas)' : '')) }}</dd></div>
                        <div><dt class="text-mute">Lactancia</dt><dd class="text-ink">{{ $yn($ctx?->is_lactating) }}</dd></div>
                        <div><dt class="text-mute">Anticoagulantes</dt><dd class="text-ink">{{ $yn($ctx?->takes_anticoagulants, collect(['Sí', $ctx?->anticoagulant_medication, $ctx?->inr_value !== null ? 'INR '.$ctx->inr_value : null, $date($ctx?->last_inr_date)])->filter()->implode(' · ')) }}</dd></div>
                        <div><dt class="text-mute">Tabaco</dt><dd class="text-ink">{{ $yn($ctx?->smoker, 'Sí'.($ctx?->smoking_frequency ? ' · '.$ctx->smoking_frequency : '')) }}</dd></div>
                        <div><dt class="text-mute">Alcohol</dt><dd class="text-ink">{{ ClinicalCatalog::label(ClinicalCatalog::ALCOHOL, $ctx?->alcohol_consumption) ?? 'Sin indicar' }}</dd></div>
                        <div><dt class="text-mute">Bruxismo</dt><dd class="text-ink">{{ $yn($ctx?->bruxism) }}</dd></div>
                        <div class="sm:col-span-2"><dt class="text-mute">Reacción a la anestesia</dt><dd class="text-ink">{{ $yn($ctx?->anesthesia_reaction, 'Sí'.($ctx?->anesthesia_reaction_details ? ' · '.$ctx->anesthesia_reaction_details : '')) }}</dd></div>
                    </dl>
                @endif
            </section>
        @endif

        @if ($canEmergency)
            <section class="card p-5" aria-labelledby="sec-emergency" data-testid="contacto-emergencia">
                <div class="mb-3 flex items-center justify-between gap-2">
                    <h2 id="sec-emergency" class="text-sm font-semibold uppercase tracking-wide text-mute">Contacto de emergencia</h2>
                    @if ($canEmergencyWrite && $editing !== 'emergency')
                        <button type="button" class="btn-outline text-sm" wire:click="editEmergency" data-testid="editar-emergencia">{{ $contact ? 'Editar' : 'Añadir' }}</button>
                    @endif
                </div>
                @if ($editing === 'emergency')
                    <form wire:submit="saveEmergency" class="grid gap-3 sm:grid-cols-2" novalidate aria-label="Contacto de emergencia">
                        <div class="sm:col-span-2"><x-input name="form.name" label="Nombre" wire:model="form.name" /></div>
                        <x-select name="form.relationship" label="Parentesco" wire:model="form.relationship" placeholder="Sin indicar">
                            @foreach (ClinicalCatalog::RELATIONSHIPS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                        </x-select>
                        <x-input name="form.phone" label="Teléfono" inputmode="tel" wire:model="form.phone" />
                        <div class="sm:col-span-2"><x-input name="form.email" label="Correo" type="email" hint="Opcional." wire:model="form.email" /></div>
                        <label class="flex items-center gap-2 text-sm text-ink sm:col-span-2"><input type="checkbox" wire:model="form.is_legal_guardian" class="size-4 accent-accent"> Es su apoderado o tutor legal</label>
                        <div class="flex justify-end gap-2 sm:col-span-2">
                            <button type="button" class="btn-ghost text-sm" wire:click="closeForm">Cancelar</button>
                            <button type="submit" class="btn-primary" data-testid="guardar-emergencia">Guardar</button>
                        </div>
                    </form>
                @elseif ($contact)
                    <dl class="grid gap-2 text-sm sm:grid-cols-2">
                        <div><dt class="text-mute">Nombre</dt><dd class="text-ink">{{ $contact->name }}</dd></div>
                        <div><dt class="text-mute">Parentesco</dt><dd class="text-ink">{{ ClinicalCatalog::label(ClinicalCatalog::RELATIONSHIPS, $contact->relationship) ?? 'Sin indicar' }}</dd></div>
                        <div><dt class="text-mute">Teléfono</dt><dd class="text-ink"><a href="tel:{{ preg_replace('/[^0-9+]/', '', $contact->phone) }}" class="underline decoration-line underline-offset-2">{{ $contact->phone }}</a></dd></div>
                        <div><dt class="text-mute">Correo</dt><dd class="text-ink">{{ $contact->email ?? '—' }}</dd></div>
                        @if ($contact->is_legal_guardian)<div class="sm:col-span-2"><dd class="text-ink-2">Es su apoderado o tutor legal.</dd></div>@endif
                    </dl>
                    @if ($canEmergencyWrite)
                        <button type="button" class="btn-ghost mt-2 text-sm text-danger" wire:click="archiveEmergency" wire:confirm="¿Quitar el contacto de emergencia? Quedará archivado.">Quitar</button>
                    @endif
                @else
                    <p class="text-sm text-mute">Sin contacto de emergencia registrado.</p>
                @endif
            </section>
        @endif
    </div>
</div>

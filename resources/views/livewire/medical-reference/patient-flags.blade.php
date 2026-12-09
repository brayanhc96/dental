<?php

use App\Models\Patient;
use App\Services\MedicalReferenceService;
use App\Services\PatientClinicalService;
use Illuminate\Support\Facades\Schema;
use Livewire\Volt\Component;

/*
 * Alertas de referencias médicas en la ficha (réplica DentalPin `medical_reference`, chips del encabezado).
 * Muestra interacciones y contraindicaciones de lo que el paciente tiene registrado y enlazado, y permite
 * enlazar cada antecedente con un ítem de la lista (solo escribe reference_id; no toca la anamnesis).
 * Ve nombres de medicamentos: exige también patients_clinical.medical.read.
 */
new class extends Component
{
    public int $patientId;

    /** @var array<string, string> clave "lista:id" => id de referencia elegido */
    public array $picks = [];

    public function mount(int $patientId): void
    {
        $this->patientId = $patientId;
    }

    private function patient(): Patient
    {
        $patient = Patient::query()->findOrFail($this->patientId);
        $this->authorize('view', $patient);
        abort_unless($this->canRead(), 403);

        return $patient;
    }

    private function canRead(): bool
    {
        $user = auth()->user();

        return (bool) ($user?->can(MedicalReferenceService::READ) && $user?->can(PatientClinicalService::MEDICAL_READ));
    }

    private function canLink(): bool
    {
        $user = auth()->user();

        return (bool) ($user?->can(MedicalReferenceService::WRITE) && $user?->can(PatientClinicalService::MEDICAL_WRITE));
    }

    public function link(string $list, int $entryId, MedicalReferenceService $svc): void
    {
        abort_unless($this->canLink(), 403);
        $value = $this->picks[$list.':'.$entryId] ?? '';
        $svc->linkPatientEntry($this->patient(), $list, $entryId, $value === '' ? null : (int) $value);
        unset($this->picks[$list.':'.$entryId]);
    }

    public function unlink(string $list, int $entryId, MedicalReferenceService $svc): void
    {
        abort_unless($this->canLink(), 403);
        $svc->linkPatientEntry($this->patient(), $list, $entryId, null);
    }

    public function with(MedicalReferenceService $svc): array
    {
        // Hasta correr la migración en la BD real, el panel no se muestra (la ficha no se rompe).
        if (! Schema::hasTable('medical_reference_medications') || ! Schema::hasColumn('patient_medications', 'reference_id')) {
            return ['visible' => false];
        }

        if (! $this->canRead()) {
            return ['visible' => false];
        }

        $patient = $this->patient();
        $labels = ['allergy' => 'Alergia', 'medication' => 'Medicamento', 'disease' => 'Enfermedad', 'surgery' => 'Cirugía'];
        $entries = [];
        $options = [];
        foreach (MedicalReferenceService::PATIENT_ENTRIES as $list => $model) {
            $nameField = $list === 'surgery' ? 'procedure' : 'name';
            $rows = $model::query()->where('patient_id', $patient->id)->where('status', 'active')->orderBy('id')->get();
            foreach ($rows as $row) {
                $entries[] = ['list' => $list, 'label' => $labels[$list], 'id' => $row->id, 'name' => (string) $row->getAttribute($nameField), 'reference_id' => $row->getAttribute('reference_id')];
            }
            $options[$list] = $svc->search($list, null, true, 500)->pluck('name', 'id')->all();
        }

        return [
            'visible' => true,
            'flags' => $svc->patientFlags($patient),
            'entries' => $entries,
            'options' => $options,
            'canLink' => $this->canLink(),
            'unlinked' => count(array_filter($entries, fn ($e) => $e['reference_id'] === null)),
        ];
    }
}; ?>

{{-- display: contents: si no hay nada que mostrar, no ocupa una celda de la grilla de la ficha. --}}
<div style="display: contents">
    @if ($visible && ($flags !== [] || $entries !== []))
        <section class="card p-5" aria-labelledby="mref-title" data-testid="alertas-referencia">
            <h2 id="mref-title" class="mb-3 text-sm font-semibold uppercase tracking-wide text-mute">Interacciones y contraindicaciones</h2>
            @if ($flags === [])
                <p class="text-sm text-ink-2">Sin interacciones ni contraindicaciones en lo enlazado.</p>
            @else
                <ul class="space-y-2" role="status">
                    @foreach ($flags as $flag)
                        <li class="rounded-lg border border-danger bg-danger-50 px-3 py-2 text-sm text-danger">
                            <span class="font-semibold">
                                @if ($flag['type'] === 'interaction')
                                    Interacción {{ $flag['involved'][0] }} + {{ $flag['involved'][1] }}
                                @else
                                    {{ $flag['involved'][0] }}: contraindicado con {{ $flag['involved'][1] }}
                                @endif
                            </span>
                            <span class="block text-ink">{{ $flag['risk_note'] }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif

            @if ($entries !== [])
                <details class="mt-3">
                    <summary class="cursor-pointer text-sm text-accent">Enlazar antecedentes con las listas ({{ $unlinked }} sin enlazar)</summary>
                    <p class="mt-2 text-xs text-mute">Solo lo enlazado se cruza para las alertas; no se compara por nombre.</p>
                    <ul class="mt-2 divide-y divide-line text-sm">
                        @foreach ($entries as $entry)
                            <li class="flex flex-wrap items-center gap-2 py-2" wire:key="mref-{{ $entry['list'] }}-{{ $entry['id'] }}">
                                <span class="w-24 text-xs text-mute">{{ $entry['label'] }}</span>
                                <span class="min-w-0 flex-1 text-ink">{{ $entry['name'] }}</span>
                                @if ($entry['reference_id'] !== null)
                                    <span class="text-xs text-ok">→ {{ $options[$entry['list']][$entry['reference_id']] ?? 'ítem inactivo' }}</span>
                                    @if ($canLink)
                                        <button type="button" class="btn-ghost text-xs" wire:click="unlink('{{ $entry['list'] }}', {{ $entry['id'] }})">Quitar enlace</button>
                                    @endif
                                @elseif ($canLink)
                                    <label class="sr-only" for="pick-{{ $entry['list'] }}-{{ $entry['id'] }}">Elemento de la lista para {{ $entry['name'] }}</label>
                                    <select id="pick-{{ $entry['list'] }}-{{ $entry['id'] }}" class="field w-48" wire:model="picks.{{ $entry['list'] }}:{{ $entry['id'] }}">
                                        <option value="">Elige de la lista…</option>
                                        @foreach ($options[$entry['list']] as $optId => $optName)
                                            <option value="{{ $optId }}">{{ $optName }}</option>
                                        @endforeach
                                    </select>
                                    <button type="button" class="btn-outline text-xs" wire:click="link('{{ $entry['list'] }}', {{ $entry['id'] }})">Enlazar</button>
                                @else
                                    <span class="text-xs text-mute">Sin enlazar</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endif
        </section>
    @endif
</div>

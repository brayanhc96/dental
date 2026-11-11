<?php

use App\Enums\PrescriptionStatus;
use App\Models\MedicationCatalog;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\PrescriptionTemplate;
use App\Services\PrescriptionService;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

new class extends Component
{
    #[Locked]
    public int $patientId = 0;

    public ?int $editingId = null;

    public string $notes = '';

    /** @var list<array{medication_catalog_id?: int|null, drug_name: string, presentation?: string, dose: string, frequency: string, duration?: string, quantity?: string, instructions?: string}> */
    public array $lines = [];

    public string $medicationSearch = '';

    public ?int $quickTemplateId = null;

    public string $voidReason = '';

    public ?int $voidTargetId = null;

    public function mount(int $patientId): void
    {
        abort_unless(auth()->user()?->can('prescriptions.view'), 403);
        $this->patientId = $patientId;
    }

    public function startNew(PrescriptionService $service): void
    {
        abort_unless(auth()->user()?->can('prescriptions.issue'), 403);
        $user = auth()->user();
        abort_unless($user !== null, 403);

        $rx = $service->createDraft($this->patient(), $user);
        $this->editingId = $rx->id;
        $this->notes = '';
        $this->lines = [];
        $this->medicationSearch = '';
        $this->quickTemplateId = null;
    }

    public function edit(int $id): void
    {
        $rx = $this->findEditable($id);
        $this->editingId = $rx->id;
        $this->notes = (string) ($rx->notes ?? '');
        $this->lines = $rx->items->map(fn ($item) => [
            'medication_catalog_id' => $item->medication_catalog_id,
            'drug_name' => $item->drug_name,
            'presentation' => $item->presentation ?? '',
            'dose' => $item->dose,
            'frequency' => $item->frequency,
            'duration' => $item->duration ?? '',
            'quantity' => $item->quantity ?? '',
            'instructions' => $item->instructions ?? '',
        ])->all();
    }

    public function cancelEditor(): void
    {
        $this->editingId = null;
        $this->lines = [];
        $this->notes = '';
        $this->medicationSearch = '';
        $this->quickTemplateId = null;
        $this->resetErrorBag();
    }

    public function addFromCatalog(int $catalogId): void
    {
        abort_unless(auth()->user()?->can('prescriptions.issue'), 403);
        $item = MedicationCatalog::query()->whereKey($catalogId)->firstOrFail();
        $presentation = trim($item->form.($item->concentration ? ' · '.$item->concentration : ''));

        $this->lines[] = [
            'medication_catalog_id' => $item->id,
            'drug_name' => $item->generic_name,
            'presentation' => $presentation,
            'dose' => $item->suggested_dose ?? '1 dosis',
            'frequency' => $item->suggested_frequency ?? 'según indicación',
            'duration' => $item->suggested_duration ?? '',
            'quantity' => '',
            'instructions' => '',
        ];
        $this->medicationSearch = '';
    }

    public function addBlankLine(): void
    {
        abort_unless(auth()->user()?->can('prescriptions.issue'), 403);
        $this->lines[] = [
            'drug_name' => '',
            'presentation' => '',
            'dose' => '',
            'frequency' => '',
            'duration' => '',
            'quantity' => '',
            'instructions' => '',
        ];
    }

    public function removeLine(int $index): void
    {
        unset($this->lines[$index]);
        $this->lines = array_values($this->lines);
    }

    public function applyTemplate(PrescriptionService $service): void
    {
        abort_unless(auth()->user()?->can('prescriptions.issue'), 403);
        if ($this->quickTemplateId === null) {
            return;
        }

        $template = PrescriptionTemplate::query()->whereKey($this->quickTemplateId)->firstOrFail();
        $this->lines = array_merge($this->lines, $template->items);

        if ($this->editingId === null) {
            $user = auth()->user();
            abort_unless($user !== null, 403);
            $rx = $service->createDraft($this->patient(), $user);
            $this->editingId = $rx->id;
        }
    }

    public function saveDraft(PrescriptionService $service): void
    {
        $rx = $this->findEditable((int) $this->editingId);
        $service->syncDraftItems($rx, $this->lines, $this->notes);
        session()->flash('status', 'Borrador guardado.');
        $this->cancelEditor();
    }

    public function issue(PrescriptionService $service): void
    {
        $user = auth()->user();
        abort_unless($user !== null, 403);
        $rx = $this->findEditable((int) $this->editingId);
        $service->syncDraftItems($rx, $this->lines, $this->notes);
        $service->issue($rx->fresh(['items']), $user);
        session()->flash('status', 'Receta emitida.');
        $this->cancelEditor();
    }

    public function promptVoid(int $id): void
    {
        abort_unless(auth()->user()?->can('prescriptions.issue'), 403);
        $this->voidTargetId = $id;
        $this->voidReason = '';
    }

    public function cancelVoid(): void
    {
        $this->voidTargetId = null;
        $this->voidReason = '';
    }

    public function voidPrescription(PrescriptionService $service): void
    {
        $user = auth()->user();
        abort_unless($user !== null, 403);
        $rx = Prescription::query()->where('patient_id', $this->patientId)->whereKey($this->voidTargetId)->firstOrFail();
        $this->authorize('void', $rx);
        $service->void($rx, $user, $this->voidReason);
        session()->flash('status', 'Receta anulada.');
        $this->cancelVoid();
    }

    public function with(): array
    {
        $user = auth()->user();
        $canIssue = $user?->can('prescriptions.issue') ?? false;
        $patient = $this->patient()->load('medicalHistory');

        $catalogHits = [];
        if ($canIssue && mb_strlen(trim($this->medicationSearch)) >= 2) {
            $q = '%'.trim($this->medicationSearch).'%';
            $catalogHits = MedicationCatalog::query()
                ->where('is_active', true)
                ->where(function ($builder) use ($q): void {
                    $builder->where('generic_name', 'like', $q)
                        ->orWhere('concentration', 'like', $q);
                })
                ->orderBy('generic_name')
                ->limit(12)
                ->get();
        }

        return [
            'patient' => $patient,
            'canIssue' => $canIssue,
            'prescriptions' => Prescription::query()
                ->where('patient_id', $this->patientId)
                ->with(['dentist', 'items'])
                ->orderByDesc('id')
                ->get(),
            'catalogHits' => $catalogHits,
            'templates' => PrescriptionTemplate::query()->orderBy('name')->get(),
            'allergyAlert' => $patient->medicalAlerts($user),
        ];
    }

    private function patient(): Patient
    {
        return Patient::query()->whereKey($this->patientId)->firstOrFail();
    }

    private function findEditable(int $id): Prescription
    {
        $rx = Prescription::query()
            ->where('patient_id', $this->patientId)
            ->whereKey($id)
            ->with('items')
            ->firstOrFail();
        $this->authorize('update', $rx);

        return $rx;
    }
}; ?>

<div class="space-y-4">
    @if (session('status'))
        <p class="rounded-lg border border-line bg-canvas px-4 py-2 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif

    @if ($allergyAlert !== [])
        <div class="rounded-lg border border-amber-500/40 bg-amber-500/10 px-4 py-3 text-sm text-ink" role="alert">
            <p class="font-semibold">Alertas del paciente</p>
            <ul class="mt-1 list-inside list-disc text-ink-2">
                @foreach ($allergyAlert as $alert)
                    <li>{{ $alert }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($editingId === null)
        <div class="flex flex-wrap items-center gap-2">
            @if ($canIssue)
                <button type="button" wire:click="startNew" class="btn-primary">Nueva receta</button>
                <div class="flex flex-wrap items-center gap-2">
                    <label for="quick-template" class="text-sm text-mute">Plantilla rápida</label>
                    <select id="quick-template" wire:model.live="quickTemplateId" class="input max-w-xs text-sm">
                        <option value="">— Elegir —</option>
                        @foreach ($templates as $template)
                            <option value="{{ $template->id }}">{{ $template->name }}</option>
                        @endforeach
                    </select>
                    <button type="button" wire:click="applyTemplate" @disabled($quickTemplateId === null) class="btn-outline text-sm">Aplicar plantilla</button>
                </div>
            @endif
        </div>

        <div class="overflow-x-auto rounded-lg border border-line">
            <table class="min-w-full text-left text-sm">
                <thead class="border-b border-line bg-canvas text-mute">
                    <tr>
                        <th class="px-3 py-2 font-semibold">N.°</th>
                        <th class="px-3 py-2 font-semibold">Estado</th>
                        <th class="px-3 py-2 font-semibold">Emitida</th>
                        <th class="px-3 py-2 font-semibold">Profesional</th>
                        <th class="px-3 py-2 font-semibold">Ítems</th>
                        <th class="px-3 py-2 font-semibold">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($prescriptions as $rx)
                        <tr class="border-b border-line last:border-0" wire:key="rx-{{ $rx->id }}">
                            <td class="px-3 py-2 font-mono text-ink">{{ $rx->number }}</td>
                            <td class="px-3 py-2">
                                <span @class([
                                    'rounded px-2 py-0.5 text-xs font-semibold',
                                    'bg-mute/20 text-mute' => $rx->status === PrescriptionStatus::Draft,
                                    'bg-emerald-500/15 text-emerald-800' => $rx->status === PrescriptionStatus::Issued,
                                    'bg-red-500/15 text-red-800' => $rx->status === PrescriptionStatus::Voided,
                                ])>{{ $rx->status->label() }}</span>
                            </td>
                            <td class="px-3 py-2 text-ink-2">{{ $rx->issued_on?->format('d/m/Y') ?? '—' }}</td>
                            <td class="px-3 py-2 text-ink-2">{{ $rx->dentist?->name ?? '—' }}</td>
                            <td class="px-3 py-2 text-ink-2">{{ $rx->items->count() }}</td>
                            <td class="px-3 py-2">
                                <div class="flex flex-wrap gap-2">
                                    @if ($rx->status === PrescriptionStatus::Draft && $canIssue)
                                        <button type="button" wire:click="edit({{ $rx->id }})" class="btn-outline text-xs">Editar</button>
                                    @endif
                                    @if ($rx->status === PrescriptionStatus::Issued)
                                        <a href="{{ route('prescriptions.pdf', $rx) }}" class="btn-outline text-xs" target="_blank" rel="noopener">PDF</a>
                                    @endif
                                    @if ($rx->status === PrescriptionStatus::Issued && $canIssue)
                                        <button type="button" wire:click="promptVoid({{ $rx->id }})" class="btn-outline text-xs text-red-700">Anular</button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-3 py-6 text-center text-mute">Aún no hay recetas para este paciente.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @else
        <div class="card space-y-4 p-5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 class="text-sm font-semibold uppercase tracking-wide text-mute">Editar borrador</h3>
                <button type="button" wire:click="cancelEditor" class="btn-outline text-sm">Cerrar</button>
            </div>

            <div class="relative">
                <label for="med-search" class="text-sm font-medium text-ink">Buscar en catálogo</label>
                <input id="med-search" type="search" wire:model.live.debounce.300ms="medicationSearch" class="input mt-1 w-full" placeholder="Nombre o concentración" autocomplete="off" />
                @if ($catalogHits !== [])
                    <ul class="absolute z-10 mt-1 max-h-48 w-full overflow-y-auto rounded-lg border border-line bg-white shadow-lg">
                        @foreach ($catalogHits as $hit)
                            <li>
                                <button type="button" wire:click="addFromCatalog({{ $hit->id }})" class="block w-full px-3 py-2 text-left text-sm hover:bg-canvas">
                                    <span class="font-medium text-ink">{{ $hit->generic_name }}</span>
                                    <span class="text-mute"> · {{ $hit->form }} @if($hit->concentration) · {{ $hit->concentration }} @endif</span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            <div class="space-y-3">
                @foreach ($lines as $index => $line)
                    <div class="grid gap-2 rounded-lg border border-line p-3 sm:grid-cols-2" wire:key="line-{{ $index }}">
                        <div class="sm:col-span-2">
                            <label class="text-xs text-mute">Medicamento</label>
                            <input type="text" wire:model="lines.{{ $index }}.drug_name" class="input mt-1 w-full text-sm" />
                        </div>
                        <div>
                            <label class="text-xs text-mute">Presentación</label>
                            <input type="text" wire:model="lines.{{ $index }}.presentation" class="input mt-1 w-full text-sm" />
                        </div>
                        <div>
                            <label class="text-xs text-mute">Dosis</label>
                            <input type="text" wire:model="lines.{{ $index }}.dose" class="input mt-1 w-full text-sm" />
                        </div>
                        <div>
                            <label class="text-xs text-mute">Frecuencia</label>
                            <input type="text" wire:model="lines.{{ $index }}.frequency" class="input mt-1 w-full text-sm" />
                        </div>
                        <div>
                            <label class="text-xs text-mute">Duración</label>
                            <input type="text" wire:model="lines.{{ $index }}.duration" class="input mt-1 w-full text-sm" />
                        </div>
                        <div class="flex items-end">
                            <button type="button" wire:click="removeLine({{ $index }})" class="btn-outline text-xs text-red-700">Quitar</button>
                        </div>
                    </div>
                @endforeach
                <button type="button" wire:click="addBlankLine" class="btn-outline text-sm">Agregar línea manual</button>
            </div>

            <div>
                <label for="rx-notes" class="text-sm font-medium text-ink">Observaciones</label>
                <textarea id="rx-notes" wire:model="notes" rows="2" class="input mt-1 w-full text-sm"></textarea>
            </div>

            <div class="flex flex-wrap gap-2">
                <button type="button" wire:click="saveDraft" class="btn-outline">Guardar borrador</button>
                <button type="button" wire:click="issue" class="btn-primary">Emitir receta</button>
            </div>
        </div>
    @endif

    @if ($voidTargetId !== null)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" role="dialog" aria-modal="true">
            <div class="card w-full max-w-md p-5">
                <h3 class="text-sm font-semibold text-ink">Anular receta</h3>
                <p class="mt-2 text-sm text-mute">La receta emitida quedará anulada. No se borra del historial.</p>
                <label for="void-reason" class="mt-3 block text-sm font-medium text-ink">Motivo</label>
                <textarea id="void-reason" wire:model="voidReason" rows="3" class="input mt-1 w-full text-sm"></textarea>
                @error('void_reason') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" wire:click="cancelVoid" class="btn-outline">Cancelar</button>
                    <button type="button" wire:click="voidPrescription" class="btn-primary bg-red-700 hover:bg-red-800">Confirmar anulación</button>
                </div>
            </div>
        </div>
    @endif
</div>

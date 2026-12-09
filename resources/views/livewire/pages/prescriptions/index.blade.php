<?php

use App\Enums\PrescriptionStatus;
use App\Models\MedicationCatalogItem;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\PrescriptionTemplate;
use App\Services\PrescriptionService;
use App\Support\ClinicClock;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

/*
 * Recetas de un paciente (réplica funcional de DentalPin `prescriptions`): listado, borrador con
 * líneas libres o desde el catálogo/plantillas, emitir y anular con confirmación, PDF y banner de alergias.
 */
new #[Layout('layouts.app')] class extends Component
{
    public Patient $patient;

    public bool $showEditor = false;

    /** Borrador que se edita (null = receta nueva). */
    public ?int $editingId = null;

    /** @var list<array<string, mixed>> */
    public array $lines = [];

    public string $notes = '';

    public string $templateName = '';

    public string $catalogSearch = '';

    /** @var array{kind: string, id: int}|null */
    public ?array $pending = null;

    public function mount(Patient $patient): void
    {
        abort_unless(auth()->user()?->can('prescriptions.view'), 403);
        $this->authorize('view', $patient);
        $this->patient = $patient;
    }

    private function authorizeWrite(): void
    {
        abort_unless(auth()->user()?->can('prescriptions.write'), 403);
    }

    private function authorizeIssue(): void
    {
        abort_unless(auth()->user()?->can('prescriptions.issue'), 403);
    }

    private function findPrescription(int $id): Prescription
    {
        return Prescription::query()->where('patient_id', $this->patient->id)->findOrFail($id);
    }

    /** @return array<string, mixed> */
    private function blankLine(): array
    {
        return ['catalog_ref' => null, 'medication_name' => '', 'dosage' => '', 'unit' => '', 'route' => '', 'frequency' => '', 'duration' => '', 'instructions' => ''];
    }

    /**
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    private function toFormLine(array $line): array
    {
        $out = $this->blankLine();

        foreach ($out as $key => $default) {
            $out[$key] = $key === 'catalog_ref' ? ($line[$key] ?? null) : (string) ($line[$key] ?? '');
        }

        return $out;
    }

    public function startNew(): void
    {
        $this->authorizeWrite();
        $this->editingId = null;
        $this->lines = [$this->blankLine()];
        $this->notes = '';
        $this->templateName = '';
        $this->catalogSearch = '';
        $this->resetErrorBag();
        $this->showEditor = true;
    }

    public function editDraft(int $id): void
    {
        $this->authorizeWrite();
        $prescription = $this->findPrescription($id);

        if (! $prescription->isDraft()) {
            session()->flash('error', 'Solo se puede editar una receta en borrador.');

            return;
        }

        $this->editingId = $prescription->id;
        $this->lines = $prescription->items->map(fn ($item) => $this->toFormLine($item->only(['catalog_ref', 'medication_name', 'dosage', 'unit', 'route', 'frequency', 'duration', 'instructions'])))->all();
        $this->notes = (string) $prescription->notes;
        $this->templateName = '';
        $this->catalogSearch = '';
        $this->resetErrorBag();
        $this->showEditor = true;
    }

    public function closeEditor(): void
    {
        $this->showEditor = false;
        $this->editingId = null;
        $this->lines = [];
        $this->resetErrorBag();
    }

    public function addLine(): void
    {
        $this->lines[] = $this->blankLine();
    }

    public function removeLine(int $index): void
    {
        unset($this->lines[$index]);
        $this->lines = array_values($this->lines);
    }

    public function addFromCatalog(int $id, PrescriptionService $service): void
    {
        $this->authorizeWrite();
        abort_unless(auth()->user()?->can('medication_catalog.view'), 403);
        $line = $service->lineFromCatalog(MedicationCatalogItem::query()->active()->findOrFail($id));

        // Si la última línea está vacía, se llena esa en vez de añadir otra.
        $last = array_key_last($this->lines);

        if ($last !== null && trim((string) $this->lines[$last]['medication_name']) === '') {
            $this->lines[$last] = $line;
        } else {
            $this->lines[] = $line;
        }

        $this->catalogSearch = '';
    }

    public function applyTemplate(int $id): void
    {
        $this->authorizeWrite();
        $template = PrescriptionTemplate::query()->findOrFail($id);
        $this->lines = array_map(fn (array $line) => $this->toFormLine($line), $template->items);
    }

    public function save(PrescriptionService $service): void
    {
        $this->authorizeWrite();
        $this->resetErrorBag();

        try {
            if ($this->editingId !== null) {
                $service->updateDraft($this->findPrescription($this->editingId), $this->lines, $this->notes);
            } else {
                $service->createDraft($this->patient, auth()->user(), $this->lines, $this->notes);
            }
        } catch (ValidationException $e) {
            $this->setErrorBag($e->errors());

            return;
        }

        $message = $this->editingId !== null ? 'Borrador actualizado.' : 'Receta guardada como borrador.';
        $this->closeEditor();
        session()->flash('status', $message);
    }

    public function saveAsTemplate(PrescriptionService $service): void
    {
        $this->authorizeWrite();
        $this->resetErrorBag();

        try {
            $template = $service->createTemplate($this->templateName, $this->lines);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->errors());

            return;
        }

        $this->templateName = '';
        session()->flash('status', 'Plantilla «'.$template->name.'» guardada.');
    }

    public function askConfirm(string $kind, int $id): void
    {
        $this->authorizeIssue();
        abort_unless(in_array($kind, ['issue', 'cancel'], true), 404);
        $this->findPrescription($id);
        $this->pending = ['kind' => $kind, 'id' => $id];
    }

    public function dismissConfirm(): void
    {
        $this->pending = null;
    }

    public function confirm(PrescriptionService $service): void
    {
        $this->authorizeIssue();
        $pending = $this->pending;
        $this->pending = null;

        if ($pending === null) {
            return;
        }

        abort_unless(in_array($pending['kind'] ?? null, ['issue', 'cancel'], true), 404);

        $prescription = $this->findPrescription((int) $pending['id']);

        try {
            if ($pending['kind'] === 'issue') {
                $service->issue($prescription, auth()->user());
                session()->flash('status', 'Receta emitida. Ya puedes descargar el PDF.');
            } else {
                $service->cancel($prescription);
                session()->flash('status', 'Receta anulada.');
            }
        } catch (ValidationException $e) {
            session()->flash('error', collect($e->errors())->flatten()->first());
        }
    }

    public function with(): array
    {
        $service = app(PrescriptionService::class);
        $user = auth()->user();
        $canWrite = (bool) $user?->can('prescriptions.write');
        $search = trim($this->catalogSearch);
        $canCatalog = (bool) $user?->can('medication_catalog.view');

        return [
            'prescriptions' => $service->listForPatient($this->patient),
            // Mismo criterio que la ficha: el detalle de alergias solo con clinical.view o clinical.alerts.view.
            'warnings' => $user?->can('clinical.view') || $user?->can('clinical.alerts.view')
                ? $service->warnings($this->patient)
                : ['allergies' => [], 'interaction_flags' => []],
            'templates' => $canWrite ? $service->templates() : collect(),
            'canWrite' => $canWrite,
            'canIssue' => (bool) $user?->can('prescriptions.issue'),
            'canCatalog' => $canCatalog,
            'hasLicense' => filled($user?->cop_number),
            'catalogResults' => $this->showEditor && $canCatalog && mb_strlen($search) >= 2
                ? MedicationCatalogItem::query()->active()
                    ->where('name', 'like', '%'.addcslashes($search, '%_\\').'%')
                    ->orderBy('name')->limit(8)->get()
                : collect(),
        ];
    }
}; ?>

<div>
    <x-page-header title="Recetas" :subtitle="$patient->full_name.' · '.$patient->clinical_record_number" :back="route('patients.show', $patient)">
        <x-slot:actions>
            @if ($canCatalog)
                <a href="{{ route('settings.medications.index') }}" wire:navigate class="btn-outline">Medicamentos</a>
            @endif
            @if ($canWrite)
                <a href="{{ route('settings.prescription-templates.index') }}" wire:navigate class="btn-outline">Plantillas</a>
                <button type="button" class="btn-primary" wire:click="startNew" data-testid="nueva-receta">Nueva receta</button>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if (session('status'))
        <p class="mb-4 rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif
    @if (session('error'))
        <p class="mb-4 rounded-lg border border-danger bg-danger-50 px-4 py-3 text-sm text-danger" role="alert">{{ session('error') }}</p>
    @endif

    @php($safety = [...$warnings['allergies'], ...$warnings['interaction_flags']])
    @if ($safety !== [])
        <div class="mb-4 rounded-lg border border-warn bg-warn-50 px-4 py-3 text-sm text-ink" role="note" data-testid="aviso-seguridad">
            <p class="font-semibold text-warn"><i class="ph ph-warning" aria-hidden="true"></i> Revisar antes de emitir</p>
            <p class="mt-1">{{ implode(' · ', $safety) }}</p>
        </div>
    @endif

    @if ($canWrite && $showEditor)
        <form wire:submit="save" class="card mb-4 grid gap-3 p-4" aria-label="{{ $editingId !== null ? 'Editar borrador de receta' : 'Nueva receta' }}" novalidate>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="text-sm font-semibold text-ink">{{ $editingId !== null ? 'Editar borrador' : 'Borrador de receta' }}</p>
                <button type="button" class="btn-ghost text-sm" wire:click="closeEditor">Cerrar</button>
            </div>

            @if ($templates->isNotEmpty())
                <div>
                    <span class="field-label">Llenar con una plantilla</span>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($templates as $template)
                            <button type="button" wire:key="tpl-{{ $template->id }}" class="rounded-full border border-line px-3 py-1 text-xs text-ink-2 hover:border-accent" wire:click="applyTemplate({{ $template->id }})">{{ $template->name }}</button>
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($canCatalog)
                <div>
                    <x-input name="catalogSearch" label="Añadir desde el catálogo" placeholder="Escribe al menos 2 letras del medicamento" autocomplete="off" wire:model.live.debounce.300ms="catalogSearch" />
                    @if ($catalogResults->isNotEmpty())
                        <ul class="mt-1 max-h-48 overflow-y-auto rounded-lg border border-line bg-card text-sm" role="listbox" aria-label="Medicamentos encontrados">
                            @foreach ($catalogResults as $med)
                                <li wire:key="med-{{ $med->id }}">
                                    <button type="button" class="w-full px-3 py-2 text-left hover:bg-accent-50" wire:click="addFromCatalog({{ $med->id }})">
                                        {{ $med->name }} <span class="text-xs text-mute">{{ $med->form->label() }}{{ $med->strength() !== '' ? ' · '.$med->strength() : '' }}</span>
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    @elseif (mb_strlen(trim($catalogSearch)) >= 2)
                        <p class="field-hint">Sin coincidencias en el catálogo. Puedes escribir el medicamento a mano.</p>
                    @endif
                </div>
            @endif

            <x-field-error name="items" id="items-error" />

            @foreach ($lines as $i => $line)
                <fieldset wire:key="line-{{ $i }}" class="grid gap-2 rounded-lg border border-line p-3 sm:grid-cols-3">
                    <legend class="px-1 text-xs font-semibold text-mute">Medicamento {{ $i + 1 }}</legend>
                    <div class="sm:col-span-2">
                        <x-input name="lines.{{ $i }}.medication_name" label="Medicamento" wire:model="lines.{{ $i }}.medication_name" />
                    </div>
                    <div class="flex items-end justify-end">
                        <button type="button" class="btn-ghost text-sm" wire:click="removeLine({{ $i }})" aria-label="Eliminar línea {{ $i + 1 }}">
                            <i class="ph ph-x" aria-hidden="true"></i> Quitar
                        </button>
                    </div>
                    <x-input name="lines.{{ $i }}.dosage" label="Dosis" wire:model="lines.{{ $i }}.dosage" />
                    <x-input name="lines.{{ $i }}.unit" label="Unidad" wire:model="lines.{{ $i }}.unit" />
                    <x-input name="lines.{{ $i }}.route" label="Vía" placeholder="Ej.: oral" wire:model="lines.{{ $i }}.route" />
                    <x-input name="lines.{{ $i }}.frequency" label="Frecuencia" placeholder="Ej.: cada 8 horas" wire:model="lines.{{ $i }}.frequency" />
                    <x-input name="lines.{{ $i }}.duration" label="Duración" placeholder="Ej.: 7 días" wire:model="lines.{{ $i }}.duration" />
                    <x-input name="lines.{{ $i }}.instructions" label="Indicaciones" placeholder="Ej.: después de comer" wire:model="lines.{{ $i }}.instructions" />
                </fieldset>
            @endforeach

            <div>
                <button type="button" class="btn-outline text-sm" wire:click="addLine" data-testid="anadir-linea"><i class="ph ph-plus" aria-hidden="true"></i> Añadir medicamento</button>
            </div>

            <x-textarea name="notes" label="Notas" rows="2" hint="Opcional. Se imprimen en la receta." wire:model="notes" />

            <div class="grid gap-2 sm:grid-cols-[1fr_auto] sm:items-end">
                <x-input name="template_name" label="Guardar estas líneas como plantilla" placeholder="Nombre de la plantilla" wire:model="templateName" />
                <button type="button" class="btn-outline" wire:click="saveAsTemplate" data-testid="guardar-plantilla">Guardar como plantilla</button>
            </div>

            <div class="flex justify-end gap-2">
                <button type="button" class="btn-ghost" wire:click="closeEditor">Cancelar</button>
                <button type="submit" class="btn-primary" data-testid="guardar-receta">Guardar borrador</button>
            </div>
        </form>
    @endif

    @if ($pending !== null)
        <div class="card mb-4 border-accent p-4" role="alertdialog" aria-labelledby="confirmar-receta-titulo" data-testid="confirmar-receta">
            <p id="confirmar-receta-titulo" class="font-semibold text-ink">{{ $pending['kind'] === 'issue' ? 'Emitir receta' : 'Anular receta' }}</p>
            <p class="mt-1 text-sm text-ink-2">
                {{ $pending['kind'] === 'issue' ? '¿Emitir esta receta? Ya no se podrá editar; para corregirla tendrás que anularla y hacer otra.' : '¿Anular esta receta? No se puede deshacer.' }}
            </p>
            @if ($pending['kind'] === 'issue' && ! $hasLicense)
                <p class="mt-1 text-sm text-warn" data-testid="aviso-sin-cop">Tu usuario no tiene número COP: la receta saldrá sin él. Puedes añadirlo en Configuración → Equipo.</p>
            @endif
            <div class="mt-3 flex justify-end gap-2">
                <button type="button" class="btn-ghost" wire:click="dismissConfirm">Volver</button>
                <button type="button" class="btn-primary" wire:click="confirm" data-testid="confirmar-accion">{{ $pending['kind'] === 'issue' ? 'Emitir' : 'Anular' }}</button>
            </div>
        </div>
    @endif

    @if ($prescriptions->isEmpty())
        <div class="card mb-4">
            <x-empty-state icon="ph-prescription" title="Aún no hay recetas">
                @if ($canWrite)
                    Crea la primera con «Nueva receta».
                @else
                    Cuando el odontólogo emita una, aparecerá aquí.
                @endif
            </x-empty-state>
        </div>
    @else
        <ul class="grid gap-3" aria-label="Recetas del paciente">
            @foreach ($prescriptions as $rx)
                <li wire:key="rx-{{ $rx->id }}" class="card p-4" data-testid="receta-{{ $rx->id }}">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="text-sm">
                            <span class="font-semibold text-ink">{{ $rx->issued_at ? ClinicClock::toLocal($rx->issued_at)->format('d/m/Y') : 'Sin emitir' }}</span>
                            <span class="text-mute"> — {{ $rx->items->count() }} {{ $rx->items->count() === 1 ? 'medicamento' : 'medicamentos' }}</span>
                            @if ($rx->prescriber_name)
                                <span class="text-mute"> · {{ $rx->prescriber_name }}{{ $rx->license_number ? ' (COP '.$rx->license_number.')' : '' }}</span>
                            @endif
                        </div>
                        <x-badge-status :status="$rx->status" />
                    </div>
                    <ul class="mt-2 grid gap-0.5 text-sm text-ink-2">
                        @foreach ($rx->items as $item)
                            <li wire:key="rx-{{ $rx->id }}-item-{{ $item->id }}">{{ $item->summary() }}@if ($item->instructions)<span class="text-mute"> · {{ $item->instructions }}</span>@endif</li>
                        @endforeach
                    </ul>
                    @if ($rx->notes)
                        <p class="mt-2 text-xs text-mute">Notas: {{ $rx->notes }}</p>
                    @endif
                    <div class="mt-3 flex flex-wrap gap-2">
                        @if ($rx->status === PrescriptionStatus::Draft)
                            @if ($canWrite)
                                <button type="button" class="btn-outline text-sm" wire:click="editDraft({{ $rx->id }})">Editar</button>
                            @endif
                            @if ($canIssue)
                                <button type="button" class="btn-primary text-sm" wire:click="askConfirm('issue', {{ $rx->id }})" data-testid="emitir-{{ $rx->id }}">Emitir</button>
                            @endif
                        @endif
                        @if ($rx->status === PrescriptionStatus::Issued)
                            <a href="{{ route('prescriptions.pdf', $rx) }}" class="btn-outline text-sm" data-testid="pdf-{{ $rx->id }}"><i class="ph ph-download-simple" aria-hidden="true"></i> PDF</a>
                        @endif
                        @if ($canIssue && $rx->status !== PrescriptionStatus::Cancelled)
                            <button type="button" class="btn-ghost text-sm" wire:click="askConfirm('cancel', {{ $rx->id }})" data-testid="anular-{{ $rx->id }}">Anular</button>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</div>

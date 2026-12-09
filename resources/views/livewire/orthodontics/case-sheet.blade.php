<?php

use App\Enums\OrthoApplianceType;
use App\Enums\OrthoHygiene;
use App\Models\OrthoCase;
use App\Models\Patient;
use App\Models\TreatmentPlan;
use App\Models\TreatmentPlanItem;
use App\Services\OrthodonticsService;
use App\Support\ClinicClock;
use App\Support\OrthoCatalog;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

/*
 * Ficha de un caso de ortodoncia (réplica DentalPin `OrthoCaseSheet`): «en boca ahora», mes X de ~N,
 * próximo control, estado, vínculo con el plan de tratamiento, fotos (galería del paciente) y controles.
 * Se usa en la bandeja /ortodoncia y en la pestaña del paciente. Diagnóstico, motivo y observaciones
 * clínicas solo con `clinical.view` (recepción lee el caso, no la historia clínica).
 */
new class extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $caseId = 0;

    /** Formulario abierto: '' · 'control' · 'status' · 'plan' · 'edit'. */
    public string $panel = '';

    /** @var array<string, mixed> */
    public array $ctl = [];

    public string $newStatus = '';

    public string $statusNote = '';

    public string $planId = '';

    public string $itemId = '';

    /** @var array<string, string> */
    public array $edit = [];

    public $photo = null;

    public function mount(int $caseId): void
    {
        $case = OrthoCase::query()->findOrFail($caseId);
        $this->authorize('view', Patient::query()->findOrFail($case->patient_id));
        $this->caseId = $case->id;
        $this->resetControl();
    }

    private function service(): OrthodonticsService
    {
        return app(OrthodonticsService::class);
    }

    private function case(): OrthoCase
    {
        return OrthoCase::query()->findOrFail($this->caseId);
    }

    private function can(string $ability): bool
    {
        return (bool) auth()->user()?->can($ability);
    }

    public function openPanel(string $panel): void
    {
        $needs = ['control' => 'orthodontics.controls.write', 'status' => 'orthodontics.cases.write', 'plan' => 'orthodontics.cases.write', 'edit' => 'orthodontics.cases.write'];
        abort_unless(isset($needs[$panel]) && $this->can($needs[$panel]), 403);
        if ($panel === 'plan') {
            abort_unless($this->can('plans.view'), 403);
        }

        $this->resetErrorBag();
        $this->resetControl();
        $case = $this->case();
        $this->newStatus = '';
        $this->statusNote = $this->can('clinical.view') ? (string) $case->status_note : '';
        $this->planId = '';
        $this->itemId = '';
        $this->edit = [
            'appliance_type' => $case->appliance_type->value,
            'estimated_months' => (string) ($case->estimated_months ?? ''),
            'professional_id' => (string) ($case->professional_id ?? ''),
            'diagnosis_notes' => $this->can('clinical.view') ? (string) $case->diagnosis_notes : '',
        ];
        $this->panel = $panel;
    }

    public function closePanel(): void
    {
        $this->panel = '';
        $this->resetErrorBag();
    }

    public function toggleWire(string $arch, string $wire): void
    {
        $key = $arch === 'upper' ? 'upper_wire' : 'lower_wire';
        $this->ctl[$key] = ($this->ctl[$key] ?? '') === $wire ? '' : $wire;
    }

    public function toggleProcedure(string $key): void
    {
        $list = (array) ($this->ctl['procedures'] ?? []);
        $this->ctl['procedures'] = in_array($key, $list, true)
            ? array_values(array_diff($list, [$key]))
            : [...$list, $key];
    }

    public function setHygiene(string $value): void
    {
        $this->ctl['hygiene'] = ($this->ctl['hygiene'] ?? '') === $value ? '' : $value;
    }

    public function setWeeks(string $weeks): void
    {
        $this->ctl['next_control_weeks'] = $weeks;
    }

    public function saveControl(): void
    {
        abort_unless($this->can('orthodontics.controls.write'), 403);

        $data = [
            'upper_wire' => (string) ($this->ctl['upper_wire'] ?? ''),
            'lower_wire' => (string) ($this->ctl['lower_wire'] ?? ''),
            'procedures' => (array) ($this->ctl['procedures'] ?? []),
            'procedures_other' => (string) ($this->ctl['procedures_other'] ?? ''),
            'aligner_number' => ($this->ctl['aligner_number'] ?? '') === '' ? null : $this->ctl['aligner_number'],
            'hygiene' => ($this->ctl['hygiene'] ?? '') === '' ? null : $this->ctl['hygiene'],
            'notes' => (string) ($this->ctl['notes'] ?? ''),
            'next_control_weeks' => ($this->ctl['next_control_weeks'] ?? '') === '' ? null : $this->ctl['next_control_weeks'],
            'appointment_id' => ($this->ctl['appointment_id'] ?? '') === '' ? null : $this->ctl['appointment_id'],
        ];

        // Texto clínico libre solo con historia clínica (recepción/asistente no lo escriben).
        if (! $this->can('clinical.view')) {
            unset($data['notes'], $data['procedures_other']);
        }

        if ($this->attempt('ctl', fn () => $this->service()->registerControl($this->case(), $data, auth()->id()))) {
            $this->done('Control registrado.');
        }
    }

    public function saveStatus(): void
    {
        abort_unless($this->can('orthodontics.cases.write'), 403);

        $case = $this->case();
        // Sin historia clínica el motivo no se ve ni se escribe: se conserva el que había.
        $note = $this->can('clinical.view') ? $this->statusNote : $case->status_note;

        if ($this->attempt('statusForm', fn () => $this->service()->changeStatus($case, $this->newStatus, $note))) {
            $this->done('Estado actualizado.');
        }
    }

    public function saveEdit(): void
    {
        abort_unless($this->can('orthodontics.cases.write'), 403);

        $data = $this->edit;
        if (! $this->can('clinical.view')) {
            unset($data['diagnosis_notes']);
        }

        if ($this->attempt('edit', fn () => $this->service()->updateCase($this->case(), $data))) {
            $this->done('Caso actualizado.');
        }
    }

    public function savePlan(): void
    {
        abort_unless($this->can('orthodontics.cases.write') && $this->can('plans.view'), 403);

        $ok = $this->attempt('planForm', function (): void {
            if ($this->planId === '' || $this->itemId === '') {
                throw ValidationException::withMessages(['plan' => 'Elige el plan y el tratamiento.']);
            }
            $this->service()->linkPlan($this->case(), (int) $this->planId, (int) $this->itemId);
        });

        if ($ok) {
            $this->done('Plan vinculado.');
        }
    }

    public function updatedPlanId(): void
    {
        $this->itemId = '';
    }

    public function unlinkPlan(): void
    {
        abort_unless($this->can('orthodontics.cases.write') && $this->can('plans.view'), 403);

        $this->service()->unlinkPlan($this->case());
        session()->flash('ortho-status', 'Plan desvinculado.');
    }

    public function updatedPhoto(): void
    {
        $case = $this->case();
        abort_unless($this->photo instanceof \Illuminate\Http\UploadedFile, 422);
        $patient = Patient::query()->findOrFail($case->patient_id);
        // Mismas reglas que subir en la galería (clinical.edit) + permiso de escritura de media.
        abort_unless($this->can('media.documents.write') && auth()->user()?->can('viewClinical', $patient) && auth()->user()?->can('editClinical', $patient), 403);

        if ($this->attempt('photoForm', fn () => $this->service()->addPhoto($case, $this->photo, auth()->id()))) {
            $this->photo = null;
            session()->flash('ortho-status', 'Foto añadida al caso y a la galería del paciente.');
        } else {
            $this->photo = null;
        }
    }

    /** Ejecuta la escritura y pasa los errores del servicio a «<form>.<campo>». */
    private function attempt(string $form, callable $write): bool
    {
        try {
            $write();
        } catch (ValidationException $e) {
            $this->setErrorBag(collect($e->errors())->mapWithKeys(fn (array $messages, string $key) => [$form.'.'.$key => $messages])->all());

            return false;
        }

        return true;
    }

    private function done(string $message): void
    {
        $this->panel = '';
        $this->resetErrorBag();
        $this->resetControl();
        session()->flash('ortho-status', $message);
        $this->dispatch('ortho-case-updated');
    }

    private function resetControl(): void
    {
        $this->ctl = [
            'upper_wire' => '', 'lower_wire' => '', 'procedures' => [], 'procedures_other' => '',
            'aligner_number' => '', 'hygiene' => '', 'notes' => '', 'next_control_weeks' => '4', 'appointment_id' => '',
        ];
    }

    public function with(): array
    {
        $service = $this->service();
        $case = OrthoCase::query()->with(['patient', 'professional', 'treatmentPlan', 'planItem'])->findOrFail($this->caseId);
        $stats = $service->annotate([$case])[$case->id];
        $clinical = $this->can('clinical.view');
        $canPhotos = $clinical && $this->can('media.documents.read');
        $settings = $service->settings();

        return [
            'case' => $case,
            'stats' => $stats,
            'month' => $case->estimated_months ? $service->monthIndex($case) : null,
            'overdue' => ! $case->status->isTerminal() && $stats['next_due'] !== null && $stats['next_due']->lt(ClinicClock::today()),
            'controls' => $service->controls($case),
            'photos' => $canPhotos ? $case->photos()->orderByDesc('patient_files.id')->get() : collect(),
            'photoCount' => $case->photos()->count(),
            'canPhotos' => $canPhotos,
            'canUpload' => $canPhotos && $this->can('media.documents.write') && $this->can('clinical.edit'),
            'clinical' => $clinical,
            'canControl' => $this->can('orthodontics.controls.write') && ! $case->status->isTerminal(),
            'canWrite' => $this->can('orthodontics.cases.write'),
            'canPlans' => $this->can('plans.view'),
            'closeSuggested' => $service->planCloseSuggested($case),
            'allowed' => [$case->status, ...$case->status->nextStatuses()],
            'wires' => $settings->wires,
            'procedures' => $settings->procedures,
            'weeks' => OrthoCatalog::NEXT_WEEKS,
            'hygienes' => OrthoHygiene::cases(),
            'appliances' => OrthoApplianceType::cases(),
            'appointments' => $this->panel === 'control' ? $service->upcomingAppointments($case) : collect(),
            'plans' => $this->panel === 'plan' ? TreatmentPlan::query()->where('patient_id', $case->patient_id)->orderByDesc('id')->get() : collect(),
            'items' => $this->panel === 'plan' && $this->planId !== ''
                ? TreatmentPlanItem::query()->where('plan_id', (int) $this->planId)->whereHas('plan', fn ($q) => $q->where('patient_id', $case->patient_id))->orderBy('sort_order')->get()
                : collect(),
            'professionals' => $this->panel === 'edit' ? $service->professionals() : collect(),
        ];
    }
}; ?>

<div class="space-y-4" data-testid="ortho-sheet">
    @if (session('ortho-status'))
        <p class="rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink" role="status">{{ session('ortho-status') }}</p>
    @endif

    <section class="card p-4" aria-labelledby="ortho-boca-{{ $case->id }}">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h2 id="ortho-boca-{{ $case->id }}" class="text-sm font-semibold text-ink">En boca actualmente</h2>
                <p class="mt-1 text-sm text-ink-2" data-testid="ortho-en-boca">
                    <span title="Arco superior">↑ {{ $case->current_upper_wire ?? 'Sin arco registrado' }}</span>
                    <span class="text-mute">·</span>
                    <span title="Arco inferior">↓ {{ $case->current_lower_wire ?? 'Sin arco registrado' }}</span>
                </p>
            </div>
            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $case->status->badgeClass() }}" data-testid="ortho-estado">{{ $case->status->label() }}</span>
        </div>

        <dl class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-sm">
            <div><dt class="sr-only">Aparato</dt><dd class="font-medium text-ink">{{ $case->appliance_type->label() }}</dd></div>
            <div><dt class="inline text-mute">Inicio:</dt> <dd class="inline tabular-nums text-ink">{{ $case->start_date->format('d/m/Y') }}</dd></div>
            @if ($month !== null)
                <div><dt class="sr-only">Avance</dt><dd class="text-ink" data-testid="ortho-mes">Mes {{ $month }} de ~{{ $case->estimated_months }}</dd></div>
            @endif
            @if ($stats['next_due'])
                <div><dt class="inline text-mute">Próximo control:</dt>
                    <dd @class(['inline tabular-nums', 'font-semibold text-danger' => $overdue, 'text-ink' => ! $overdue]) data-testid="ortho-proximo">{{ $stats['next_due']->format('d/m/Y') }}@if ($overdue) (vencido)@endif</dd></div>
            @endif
            @if ($case->professional)
                <div><dt class="inline text-mute">Ortodoncista:</dt> <dd class="inline text-ink">{{ $case->professional->name }}</dd></div>
            @endif
        </dl>

        @if ($clinical && $case->diagnosis_notes)
            <p class="mt-3 whitespace-pre-line text-sm text-ink-2"><span class="font-medium text-ink">Diagnóstico / objetivos:</span> {{ $case->diagnosis_notes }}</p>
        @endif
        @if ($clinical && $case->status_note)
            <p class="mt-1 text-xs text-mute">Motivo del estado: {{ $case->status_note }}</p>
        @endif

        <div class="mt-4 flex flex-wrap gap-2">
            @if ($canControl)
                <button type="button" class="btn-primary" wire:click="openPanel('control')" data-testid="ortho-registrar-control">
                    <i class="ph-duotone ph-plus" aria-hidden="true"></i> Registrar control
                </button>
            @endif
            @if ($canWrite)
                <button type="button" class="btn-outline" wire:click="openPanel('status')" data-testid="ortho-cambiar-estado">Cambiar estado</button>
                <button type="button" class="btn-ghost" wire:click="openPanel('edit')" data-testid="ortho-editar">Editar caso</button>
            @endif
        </div>
    </section>

    @if ($closeSuggested)
        <p class="rounded-lg border border-line bg-info-50 px-4 py-3 text-sm text-info" role="alert">Caso derivado con plan vinculado: considera cerrar el plan de tratamiento.</p>
    @endif

    {{-- Registrar control --}}
    @if ($panel === 'control' && $canControl)
        <form wire:submit="saveControl" class="card space-y-4 p-4" aria-label="Registrar control" novalidate>
            <p class="text-sm font-semibold text-ink">Registrar control</p>
            @error('ctl.form')<p class="field-error" role="alert">{{ $message }}</p>@enderror

            <fieldset>
                <legend class="field-label">Arcos (sin cambios si no eliges)</legend>
                @foreach (['upper' => '↑', 'lower' => '↓'] as $arch => $arrow)
                    <div class="mt-1 flex flex-wrap gap-1" role="group" aria-label="{{ $arch === 'upper' ? 'Arco superior' : 'Arco inferior' }}">
                        @foreach ($wires as $wire)
                            @php($on = ($ctl[$arch.'_wire'] ?? '') === $wire)
                            <button type="button" wire:click="toggleWire('{{ $arch }}', @js($wire))" aria-pressed="{{ $on ? 'true' : 'false' }}"
                                    @class(['rounded-full border px-2.5 py-1 text-xs', 'border-accent bg-accent text-white' => $on, 'border-line bg-card text-ink hover:bg-accent-50' => ! $on])>{{ $arrow }} {{ $wire }}</button>
                        @endforeach
                    </div>
                @endforeach
                <div class="mt-2 grid gap-2 sm:grid-cols-2">
                    <x-input name="ctl.upper_wire" label="Arco superior (escribir otro)" maxlength="40" wire:model="ctl.upper_wire" />
                    <x-input name="ctl.lower_wire" label="Arco inferior (escribir otro)" maxlength="40" wire:model="ctl.lower_wire" />
                </div>
            </fieldset>

            <fieldset>
                <legend class="field-label">Procedimientos</legend>
                <div class="mt-1 flex flex-wrap gap-1">
                    @foreach ($procedures as $proc)
                        @php($on = in_array($proc, $ctl['procedures'] ?? [], true))
                        <button type="button" wire:click="toggleProcedure(@js($proc))" aria-pressed="{{ $on ? 'true' : 'false' }}"
                                @class(['rounded-full border px-2.5 py-1 text-xs', 'border-accent bg-accent text-white' => $on, 'border-line bg-card text-ink hover:bg-accent-50' => ! $on])>{{ \App\Support\OrthoCatalog::procedureLabel($proc) }}</button>
                    @endforeach
                </div>
                @if ($clinical)
                    <div class="mt-2"><x-input name="ctl.procedures_other" label="Otros procedimientos" maxlength="2000" wire:model="ctl.procedures_other" /></div>
                @endif
            </fieldset>

            <div class="grid gap-3 sm:grid-cols-2">
                <fieldset>
                    <legend class="field-label">Higiene</legend>
                    <div class="mt-1 flex flex-wrap gap-1">
                        @foreach ($hygienes as $h)
                            @php($on = ($ctl['hygiene'] ?? '') === $h->value)
                            <button type="button" wire:click="setHygiene('{{ $h->value }}')" aria-pressed="{{ $on ? 'true' : 'false' }}"
                                    @class(['inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs', 'border-accent bg-accent-50 text-ink' => $on, 'border-line bg-card text-ink hover:bg-accent-50' => ! $on])>
                                <span class="inline-block size-2.5 rounded-full {{ $h->dotClass() }}" aria-hidden="true"></span>{{ $h->label() }}
                            </button>
                        @endforeach
                    </div>
                    <x-field-error name="ctl.hygiene" id="ctl-hygiene-error" />
                </fieldset>
                @if ($case->appliance_type === \App\Enums\OrthoApplianceType::Aligners)
                    <x-input name="ctl.aligner_number" type="number" min="1" label="Número de alineador" wire:model="ctl.aligner_number" />
                @endif
            </div>

            @if ($clinical)
                <x-textarea name="ctl.notes" label="Observaciones / indicaciones" maxlength="5000" wire:model="ctl.notes" />
            @endif

            <fieldset>
                <legend class="field-label">Próximo control</legend>
                <div class="mt-1 flex flex-wrap gap-1">
                    @foreach ($weeks as $w)
                        @php($on = (string) ($ctl['next_control_weeks'] ?? '') === (string) $w)
                        <button type="button" wire:click="setWeeks('{{ $w }}')" aria-pressed="{{ $on ? 'true' : 'false' }}"
                                @class(['rounded-full border px-2.5 py-1 text-xs', 'border-accent bg-accent text-white' => $on, 'border-line bg-card text-ink hover:bg-accent-50' => ! $on])>{{ $w }} semanas</button>
                    @endforeach
                    @php($on = ($ctl['next_control_weeks'] ?? '') === '')
                    <button type="button" wire:click="setWeeks('')" aria-pressed="{{ $on ? 'true' : 'false' }}"
                            @class(['rounded-full border px-2.5 py-1 text-xs', 'border-accent bg-accent text-white' => $on, 'border-line bg-card text-ink hover:bg-accent-50' => ! $on])>Sin próximo control</button>
                </div>
                <x-field-error name="ctl.next_control_weeks" id="ctl-weeks-error" />
                @if ($case->status === \App\Enums\OrthoCaseStatus::Paused)
                    <p class="field-hint">Caso en pausa: no se crea recordatorio de seguimiento.</p>
                @endif
            </fieldset>

            @if ($appointments->isNotEmpty())
                <x-select name="ctl.appointment_id" label="Cita" placeholder="—" wire:model="ctl.appointment_id">
                    @foreach ($appointments as $appt)
                        <option value="{{ $appt->id }}">{{ \App\Support\ClinicClock::toLocal($appt->starts_at)->format('d/m/Y H:i') }}</option>
                    @endforeach
                </x-select>
            @endif

            <div class="flex gap-2">
                <button type="submit" class="btn-primary" data-testid="ortho-guardar-control">Guardar control</button>
                <button type="button" class="btn-outline" wire:click="closePanel">Cerrar</button>
            </div>
        </form>
    @endif

    {{-- Cambiar estado --}}
    @if ($panel === 'status' && $canWrite)
        <form wire:submit="saveStatus" class="card space-y-3 p-4" aria-label="Cambiar estado" novalidate>
            <p class="text-sm font-semibold text-ink">Cambiar estado</p>
            <div class="flex flex-wrap gap-1" role="group" aria-label="Estados permitidos">
                @foreach ($allowed as $st)
                    @php($on = $newStatus === $st->value)
                    <button type="button" wire:click="$set('newStatus', '{{ $st->value }}')" aria-pressed="{{ $on ? 'true' : 'false' }}"
                            @class(['rounded-full border px-3 py-1 text-xs', 'border-accent bg-accent text-white' => $on, 'border-line bg-card text-ink hover:bg-accent-50' => ! $on])>{{ $st->label() }}</button>
                @endforeach
            </div>
            <x-field-error name="statusForm.status" id="status-error" />
            @if ($clinical)
                <x-input name="statusForm.status_note" label="Motivo (opcional)" maxlength="2000" wire:model="statusNote" />
            @endif
            <div class="flex gap-2">
                <button type="submit" class="btn-primary" @disabled($newStatus === '') data-testid="ortho-guardar-estado">Guardar</button>
                <button type="button" class="btn-outline" wire:click="closePanel">Cerrar</button>
            </div>
        </form>
    @endif

    {{-- Editar caso --}}
    @if ($panel === 'edit' && $canWrite)
        <form wire:submit="saveEdit" class="card grid gap-3 p-4 sm:grid-cols-2" aria-label="Editar caso" novalidate>
            <p class="text-sm font-semibold text-ink sm:col-span-2">Editar caso</p>
            <x-select name="edit.appliance_type" label="Aparato" :placeholder="null" wire:model="edit.appliance_type">
                @foreach ($appliances as $a)
                    <option value="{{ $a->value }}">{{ $a->label() }}</option>
                @endforeach
            </x-select>
            <x-input name="edit.estimated_months" type="number" min="1" max="120" label="Meses estimados" wire:model="edit.estimated_months" />
            <x-select name="edit.professional_id" label="Ortodoncista" placeholder="Sin asignar" wire:model="edit.professional_id">
                @foreach ($professionals as $pro)
                    <option value="{{ $pro->id }}">{{ $pro->name }}</option>
                @endforeach
            </x-select>
            @if ($clinical)
                <div class="sm:col-span-2"><x-textarea name="edit.diagnosis_notes" label="Diagnóstico / objetivos" maxlength="5000" wire:model="edit.diagnosis_notes" /></div>
            @endif
            <div class="flex gap-2 sm:col-span-2">
                <button type="submit" class="btn-primary" data-testid="ortho-guardar-edicion">Guardar</button>
                <button type="button" class="btn-outline" wire:click="closePanel">Cerrar</button>
            </div>
        </form>
    @endif

    {{-- Plan de tratamiento --}}
    @if ($canPlans)
        <section class="card p-4" aria-labelledby="ortho-plan-{{ $case->id }}">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 id="ortho-plan-{{ $case->id }}" class="text-sm font-semibold text-ink">Plan de tratamiento</h3>
                @if ($canWrite)
                    @if ($case->treatment_plan_id)
                        <button type="button" class="btn-ghost text-sm" wire:click="unlinkPlan" wire:confirm="¿Desvincular el plan de tratamiento?" data-testid="ortho-desvincular">Desvincular plan</button>
                    @else
                        <button type="button" class="btn-outline text-sm" wire:click="openPanel('plan')" data-testid="ortho-vincular">Vincular plan</button>
                    @endif
                @endif
            </div>
            @if ($case->treatmentPlan)
                <p class="mt-2 text-sm text-ink" data-testid="ortho-plan">
                    {{ $case->treatmentPlan->title }} <span class="text-mute">· {{ $case->treatmentPlan->status->label() }}</span>
                    @if ($case->planItem)<br><span class="text-ink-2">{{ $case->planItem->description }}</span> <span class="text-xs text-mute">({{ $case->planItem->status->label() }})</span>@endif
                </p>
                <p class="mt-1 text-xs text-mute">Los cobros se registran en Caja.</p>
            @else
                <p class="mt-2 text-sm text-mute">Sin plan vinculado (los pacientes derivados pueden seguirse sin uno).</p>
            @endif

            @if ($panel === 'plan' && $canWrite)
                <form wire:submit="savePlan" class="mt-3 grid gap-3 sm:grid-cols-2" aria-label="Vincular plan" novalidate>
                    <x-select name="planForm.plan" label="Plan" placeholder="Elige un plan" wire:model.live="planId">
                        @foreach ($plans as $plan)
                            <option value="{{ $plan->id }}">{{ $plan->title }} · {{ $plan->status->label() }}</option>
                        @endforeach
                    </x-select>
                    <x-select name="planForm.item" label="Tratamiento" placeholder="Elige el tratamiento" wire:model="itemId">
                        @foreach ($items as $item)
                            <option value="{{ $item->id }}">{{ $item->description }}@if ($item->tooth_fdi) · {{ $item->tooth_fdi }}@endif</option>
                        @endforeach
                    </x-select>
                    @if ($plans->isEmpty())
                        <p class="text-sm text-mute sm:col-span-2">Este paciente aún no tiene planes de tratamiento.</p>
                    @endif
                    <div class="flex gap-2 sm:col-span-2">
                        <button type="submit" class="btn-primary" data-testid="ortho-guardar-plan">Guardar</button>
                        <button type="button" class="btn-outline" wire:click="closePanel">Cerrar</button>
                    </div>
                </form>
            @endif
        </section>
    @endif

    {{-- Fotos --}}
    @if ($canPhotos)
        <section class="card p-4" aria-labelledby="ortho-fotos-{{ $case->id }}">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 id="ortho-fotos-{{ $case->id }}" class="text-sm font-semibold text-ink">Fotos ({{ $photoCount }})</h3>
                @if ($canUpload)
                    <label class="btn-outline cursor-pointer text-sm">
                        <i class="ph-duotone ph-camera" aria-hidden="true"></i> Añadir foto
                        <input type="file" accept="image/*" class="sr-only" wire:model="photo" data-testid="ortho-foto">
                    </label>
                @endif
            </div>
            <x-field-error name="photoForm.photo" id="ortho-photo-error" />
            <div wire:loading wire:target="photo" class="mt-2 text-xs text-mute">Subiendo…</div>
            @if ($photos->isEmpty())
                <p class="mt-2 text-sm text-mute">Aún no hay fotos del caso.</p>
            @else
                <ul class="mt-3 flex flex-wrap gap-2" data-testid="ortho-fotos">
                    @foreach ($photos as $p)
                        <li wire:key="ortho-foto-{{ $p->id }}">
                            <a href="{{ route('patients.files.show', [$case->patient_id, $p->id]) }}" target="_blank" rel="noopener" class="block focus:outline-none focus-visible:ring-2 focus-visible:ring-accent">
                                <img src="{{ route('patients.files.show', [$case->patient_id, $p->id]) }}?variant=thumb" alt="{{ $p->title ?? 'Foto del caso' }}" loading="lazy" class="size-20 rounded-lg border border-line object-cover">
                            </a>
                            <span class="mt-0.5 block text-center text-[11px] tabular-nums text-mute">{{ ($p->taken_on ?? \App\Support\ClinicClock::toLocal($p->created_at))->format('d/m/Y') }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif

    {{-- Controles --}}
    <section aria-labelledby="ortho-controles-{{ $case->id }}">
        <h3 id="ortho-controles-{{ $case->id }}" class="mb-2 text-sm font-semibold text-ink">Controles ({{ $controls->count() }})</h3>
        @if ($controls->isEmpty())
            <p class="card p-4 text-sm text-mute">Aún no hay controles.</p>
        @else
            <ul class="space-y-2" data-testid="ortho-controles">
                @foreach ($controls as $c)
                    <li class="card p-3" wire:key="ortho-ctl-{{ $c->id }}">
                        <div class="flex flex-wrap items-center gap-2 text-sm">
                            <span class="font-medium tabular-nums text-ink">{{ \App\Support\ClinicClock::toLocal($c->performed_at)->format('d/m/Y') }}</span>
                            @if ($c->upper_wire)<span class="text-ink-2">↑ {{ $c->upper_wire }}</span>@endif
                            @if ($c->lower_wire)<span class="text-ink-2">↓ {{ $c->lower_wire }}</span>@endif
                            @foreach ($c->procedures as $proc)
                                <span class="rounded-full bg-accent-50 px-2 py-0.5 text-xs text-accent">{{ \App\Support\OrthoCatalog::procedureLabel($proc) }}</span>
                            @endforeach
                            @if ($c->aligner_number)<span class="text-xs text-mute">Alineador n.º {{ $c->aligner_number }}</span>@endif
                            @if ($c->hygiene)
                                <span class="inline-flex items-center gap-1 text-xs text-ink-2"><span class="inline-block size-2.5 rounded-full {{ $c->hygiene->dotClass() }}" aria-hidden="true"></span>Higiene {{ mb_strtolower($c->hygiene->label()) }}</span>
                            @endif
                        </div>
                        @if ($clinical && $c->procedures_other)
                            <p class="mt-1 text-sm text-ink-2">Otros: {{ $c->procedures_other }}</p>
                        @endif
                        @if ($clinical && $c->notes)
                            <p class="mt-1 whitespace-pre-line text-sm text-ink-2">{{ $c->notes }}</p>
                        @endif
                        <p class="mt-1 text-xs text-mute">
                            {{ collect([
                                $c->performer?->name,
                                $c->nextDue() ? 'Próximo control: '.$c->nextDue()->format('d/m/Y') : null,
                                $c->appointment ? 'Cita: '.\App\Support\ClinicClock::toLocal($c->appointment->starts_at)->format('d/m/Y H:i') : null,
                            ])->filter()->implode(' · ') }}
                        </p>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>

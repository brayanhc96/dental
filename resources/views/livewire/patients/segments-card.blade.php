<?php

use App\Models\Patient;
use App\Models\PatientSegment;
use App\Services\PatientSegmentsService;
use Illuminate\Support\Facades\Schema;
use Livewire\Volt\Component;

new class extends Component
{
    public int $patientId;

    public bool $showAdd = false;

    public string $newName = '';

    public string $pickedSegmentId = '';

    public function mount(int $patientId): void
    {
        $this->patientId = $patientId;
    }

    private function patient(): Patient
    {
        $patient = Patient::query()->findOrFail($this->patientId);
        $this->authorize('view', $patient);
        abort_unless(auth()->user()?->can(PatientSegmentsService::READ), 403);

        return $patient;
    }

    private function canWrite(): bool
    {
        return (bool) auth()->user()?->can(PatientSegmentsService::WRITE);
    }

    public function remove(int $segmentId, PatientSegmentsService $svc): void
    {
        abort_unless($this->canWrite(), 403);
        $patient = $this->patient();
        $segment = PatientSegment::query()->findOrFail($segmentId);
        $svc->unassign($segment, $patient);
    }

    public function assignExisting(PatientSegmentsService $svc): void
    {
        abort_unless($this->canWrite(), 403);
        if ($this->pickedSegmentId === '') {
            return;
        }
        $patient = $this->patient();
        $segment = PatientSegment::query()->findOrFail((int) $this->pickedSegmentId);
        $svc->assign($segment, $patient);
        $this->pickedSegmentId = '';
    }

    public function createAndAssign(PatientSegmentsService $svc): void
    {
        abort_unless($this->canWrite(), 403);
        $name = trim($this->newName);
        if ($name === '') {
            return;
        }
        $patient = $this->patient();
        $segment = $svc->create(['name' => $name]);
        $svc->assign($segment, $patient);
        $this->newName = '';
        $this->showAdd = false;
    }

    public function with(PatientSegmentsService $svc): array
    {
        if (! Schema::hasTable('patient_segments')) {
            return ['visible' => false];
        }

        if (! auth()->user()?->can(PatientSegmentsService::READ)) {
            return ['visible' => false];
        }

        $patient = $this->patient();
        $mine = $svc->forPatient($patient);
        $mineIds = $mine->pluck('id')->all();
        $unassigned = PatientSegment::query()
            ->whereNotIn('id', $mineIds)
            ->orderBy('name')
            ->get();

        return [
            'visible' => true,
            'segments' => $mine,
            'unassigned' => $unassigned,
            'canWrite' => $this->canWrite(),
        ];
    }
}; ?>

@if ($visible)
    <section class="card p-5" aria-labelledby="patient-segments-title">
        <div class="mb-3 flex items-center gap-2">
            <h2 id="patient-segments-title" class="text-sm font-semibold uppercase tracking-wide text-mute">Grupos</h2>
            @if ($canWrite)
                <button type="button" wire:click="$toggle('showAdd')" class="btn-outline ms-auto text-xs" aria-label="Gestionar grupos">+</button>
            @endif
        </div>

        @if ($segments->isEmpty() && ! $showAdd)
            <p class="text-sm text-mute">Sin grupos asignados.</p>
        @else
            <div class="flex flex-wrap gap-1.5">
                @foreach ($segments as $segment)
                    <span wire:key="ps-{{ $segment->id }}" @class([
                        'inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium',
                        'bg-surface-2 text-ink' => ! $segment->color,
                    ]) @if ($segment->color) style="background-color: {{ $segment->color }}; color: #fff" @endif>
                        {{ $segment->name }}
                        @if ($canWrite)
                            <button type="button" wire:click="remove({{ $segment->id }})" class="opacity-80 hover:opacity-100" aria-label="Quitar del grupo">×</button>
                        @endif
                    </span>
                @endforeach
            </div>
        @endif

        @if ($showAdd && $canWrite)
            <div class="mt-3 space-y-2 border-t border-line pt-3">
                @if ($unassigned->isNotEmpty())
                    <div class="flex flex-wrap items-end gap-2">
                        <label class="min-w-[12rem] flex-1 text-sm">
                            <span class="mb-1 block text-mute">Añadir a un grupo existente</span>
                            <select wire:model="pickedSegmentId" class="w-full rounded-lg border border-line bg-surface px-3 py-2 text-sm">
                                <option value="">Elegir…</option>
                                @foreach ($unassigned as $opt)
                                    <option value="{{ $opt->id }}">{{ $opt->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <button type="button" wire:click="assignExisting" class="btn-outline text-sm">Añadir</button>
                    </div>
                @endif
                <div class="flex flex-wrap items-end gap-2">
                    <x-input name="newName" label="Nombre del nuevo grupo" wire:model="newName" maxlength="60" class="min-w-[12rem] flex-1" />
                    <button type="button" wire:click="createAndAssign" class="btn-primary text-sm">Crear y asignar</button>
                </div>
            </div>
        @endif
    </section>
@endif
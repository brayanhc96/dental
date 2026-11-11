<?php

use App\Enums\ClinicalNoteKind;
use App\Enums\DiagnosisType;
use App\Models\ClinicalNote;
use App\Models\Icd10Code;
use App\Models\Patient;
use App\Services\ClinicalNoteService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    #[Locked]
    public Patient $patient;

    public string $body = '';

    public string $kind = ClinicalNoteKind::Evolution->value;

    public string $icd10Search = '';

    public ?string $icd10Code = null;

    public string $diagnosisType = DiagnosisType::Definitive->value;

    public ?int $diagnoseNoteId = null;

    public function mount(Patient $patient, ClinicalNoteService $notes): void
    {
        $this->authorize('viewClinical', $patient);
        $notes->view($patient);
        $this->patient = $patient;
    }

    public function with(): array
    {
        $notes = ClinicalNote::query()
            ->where('patient_id', $this->patient->id)
            ->with(['author', 'diagnoses'])
            ->latest()
            ->paginate(15);

        $icd = [];

        if ($this->diagnoseNoteId !== null && strlen(trim($this->icd10Search)) >= 2) {
            $term = '%'.mb_strtolower(trim($this->icd10Search)).'%';
            $icd = Icd10Code::query()
                ->where('is_active', true)
                ->where(function ($q) use ($term) {
                    $q->whereRaw('LOWER(code) like ?', [$term])
                        ->orWhereRaw('LOWER(description) like ?', [$term]);
                })
                ->orderBy('code')
                ->limit(12)
                ->get();
        }

        return [
            'notes' => $notes,
            'icdResults' => $icd,
        ];
    }

    public function saveNote(ClinicalNoteService $notes): void
    {
        $notes->write(
            $this->patient,
            ClinicalNoteKind::from($this->kind),
            $this->body,
        );

        $this->reset('body');
        $this->resetPage();
        session()->flash('status', 'Nota guardada.');
    }

    public function signNote(int $noteId, ClinicalNoteService $notes): void
    {
        $note = ClinicalNote::query()->where('patient_id', $this->patient->id)->findOrFail($noteId);
        $notes->sign($note);
        session()->flash('status', 'Nota firmada.');
    }

    public function discardNote(int $noteId, ClinicalNoteService $notes): void
    {
        $note = ClinicalNote::query()->where('patient_id', $this->patient->id)->findOrFail($noteId);
        $notes->discard($note);
        session()->flash('status', 'Nota descartada.');
    }

    public function openDiagnose(int $noteId): void
    {
        $this->diagnoseNoteId = $noteId;
        $this->reset('icd10Search', 'icd10Code');
    }

    public function closeDiagnose(): void
    {
        $this->reset('diagnoseNoteId', 'icd10Search', 'icd10Code');
    }

    public function selectIcd10(string $code): void
    {
        $this->icd10Code = $code;
    }

    public function saveDiagnosis(ClinicalNoteService $notes): void
    {
        if ($this->diagnoseNoteId === null || $this->icd10Code === null) {
            return;
        }

        $note = ClinicalNote::query()->where('patient_id', $this->patient->id)->findOrFail($this->diagnoseNoteId);
        $notes->diagnose($note, $this->icd10Code, DiagnosisType::from($this->diagnosisType));
        $this->closeDiagnose();
        session()->flash('status', 'Diagnóstico registrado.');
    }
}; ?>

<div>
    <x-page-header
        :title="'Historia clínica'"
        :subtitle="$patient->full_name.' · '.$patient->clinical_record_number"
        :back="route('patients.show', $patient)"
    >
        <x-slot:actions>
            <a href="{{ route('patients.odontogram', $patient) }}" wire:navigate class="btn-outline">Odontograma</a>
            @can('issue-prescription', $patient)
                <a href="{{ route('patients.prescription.pdf', $patient) }}" class="btn-outline">Descargar receta</a>
            @endcan
            @can('issue-consent', $patient)
                <a href="{{ route('patients.consent.pdf', $patient) }}" class="btn-outline">Descargar consentimiento</a>
            @endcan
        </x-slot:actions>
    </x-page-header>

    @if (session('status'))
        <p class="mb-4 rounded-lg border border-ok/30 bg-ok-50 px-4 py-2 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif

    <div class="mb-6">
        <livewire:pages.patients.background :patient="$patient" />
    </div>

    @can('create', App\Models\ClinicalNote::class)
        <section class="card mb-6 p-5">
            <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-mute">Nueva nota</h2>
            <form wire:submit="saveNote" class="space-y-3">
                <div>
                    <label class="text-xs text-mute" for="note-kind">Tipo</label>
                    <select id="note-kind" wire:model="kind" class="input mt-1 w-full max-w-xs">
                        @foreach (App\Enums\ClinicalNoteKind::cases() as $case)
                            <option value="{{ $case->value }}">{{ $case->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="text-xs text-mute" for="note-body">Contenido</label>
                    <textarea id="note-body" wire:model="body" rows="4" class="input mt-1 w-full" placeholder="Evolución, plan o nota administrativa…"></textarea>
                    @error('body') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                </div>
                <button type="submit" class="btn-primary" @disabled($body === '')>Guardar nota</button>
            </form>
        </section>
    @endcan

    <section class="card p-5">
        <h2 class="mb-4 text-sm font-semibold uppercase tracking-wide text-mute">Registro</h2>

        @forelse ($notes as $note)
            <article class="border-b border-line py-4 last:border-0" wire:key="note-{{ $note->id }}">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <p class="text-sm font-semibold text-ink">{{ $note->kind->label() }}</p>
                        <p class="text-xs text-mute">
                            {{ $note->author?->name ?? '—' }}
                            · {{ $note->created_at?->timezone('America/Lima')->format('d/m/Y H:i') }}
                            @if ($note->signed_at)
                                · <span class="text-ok">Firmada</span>
                            @else
                                · <span class="text-warn">Sin firmar</span>
                            @endif
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                            @can('sign', $note)
                                @if ($note->signed_at === null)
                                    <button type="button" wire:click="signNote({{ $note->id }})" class="btn-outline text-xs">Firmar</button>
                                @endif
                            @endcan
                            @can('delete', $note)
                                @if ($note->signed_at === null)
                                    <button type="button" wire:click="discardNote({{ $note->id }})" wire:confirm="¿Descartar esta nota?" class="btn-outline text-xs text-danger">Descartar</button>
                                @endif
                            @endcan
                            @can('update', $note)
                                <button type="button" wire:click="openDiagnose({{ $note->id }})" class="btn-outline text-xs">CIE-10</button>
                            @endcan
                        </div>
                </div>
                <p class="mt-2 whitespace-pre-wrap text-sm text-ink">{{ $note->body }}</p>
                @if ($note->diagnoses->isNotEmpty())
                    <ul class="mt-2 space-y-1 text-xs text-mute">
                        @foreach ($note->diagnoses as $dx)
                            <li><span class="font-mono text-ink">{{ $dx->icd10_code }}</span> — {{ $dx->type->label() }}</li>
                        @endforeach
                    </ul>
                @endif
            </article>
        @empty
            <p class="text-sm text-mute">Aún no hay notas en esta historia.</p>
        @endforelse

        <div class="mt-4">{{ $notes->links() }}</div>
    </section>

    @if ($diagnoseNoteId !== null)
        <div class="fixed inset-0 z-50 flex items-end justify-center bg-ink/40 p-4 sm:items-center" role="dialog" aria-modal="true">
            <div class="card max-h-[90vh] w-full max-w-md overflow-y-auto p-5">
                <div class="mb-3 flex items-center justify-between">
                    <h3 class="font-semibold text-ink">Diagnóstico CIE-10</h3>
                    <button type="button" wire:click="closeDiagnose" class="text-mute hover:text-ink" aria-label="Cerrar">×</button>
                </div>
                <div class="space-y-3">
                    <input type="search" wire:model.live.debounce.300ms="icd10Search" class="input w-full" placeholder="Buscar código o descripción…" />
                    <select wire:model="diagnosisType" class="input w-full">
                        @foreach (App\Enums\DiagnosisType::cases() as $type)
                            <option value="{{ $type->value }}">{{ $type->label() }}</option>
                        @endforeach
                    </select>
                    <ul class="max-h-48 space-y-1 overflow-y-auto text-sm">
                        @forelse ($icdResults as $row)
                            <li>
                                <button type="button" wire:click="selectIcd10(@js($row->code))" @class([
                                    'w-full rounded-lg px-2 py-1.5 text-left hover:bg-accent-50',
                                    'bg-accent-50 ring-1 ring-accent' => $icd10Code === $row->code,
                                ])>
                                    <span class="font-mono">{{ $row->code }}</span> — {{ $row->description }}
                                </button>
                            </li>
                        @empty
                            @if (strlen(trim($icd10Search)) >= 2)
                                <li class="text-mute">Sin resultados.</li>
                            @else
                                <li class="text-mute">Escribe al menos 2 caracteres.</li>
                            @endif
                        @endforelse
                    </ul>
                    <button type="button" wire:click="saveDiagnosis" class="btn-primary w-full" @disabled($icd10Code === null)>Registrar</button>
                </div>
            </div>
        </div>
    @endif
</div>

<?php

use App\Enums\Dentition;
use App\Enums\FindingCondition;
use App\Models\MinsaFinding;
use App\Models\Odontogram;
use App\Models\OdontogramFinding;
use App\Models\Patient;
use App\Services\OdontogramService;
use App\Support\Fdi;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    public Patient $patient;

    public ?Odontogram $chart = null;

    public string $catalogSearch = '';

    public ?string $findingCode = null;

    public ?int $tooth = null;

    public ?int $toothTo = null;

    public ?string $arch = null;

    /** @var list<string> */
    public array $surfaces = [];

    public ?string $condition = null;

    public ?string $abbreviation = null;

    public string $voidReason = '';

    public ?int $voidFindingId = null;

    public function mount(Patient $patient): void
    {
        $this->authorize('viewClinical', $patient);
        $this->patient = $patient;
        $this->refreshChart();
    }

    public function refreshChart(): void
    {
        $this->chart = $this->patient->activeOdontogram();

        if ($this->chart !== null) {
            app(OdontogramService::class)->view($this->chart);
            $this->chart->load(['findings' => fn ($q) => $q->whereNull('voided_at')->with('catalog')]);
        }
    }

    public function with(): array
    {
        $catalog = MinsaFinding::query()
            ->where('is_active', true)
            ->when(trim($this->catalogSearch) !== '', function ($q) {
                $term = '%'.mb_strtolower(trim($this->catalogSearch)).'%';
                $q->where(function ($inner) use ($term) {
                    $inner->whereRaw('LOWER(name) like ?', [$term])
                        ->orWhereRaw('LOWER(code) like ?', [$term]);
                });
            })
            ->orderBy('sort_order')
            ->limit(40)
            ->get();

        $selected = $this->findingCode
            ? MinsaFinding::query()->find($this->findingCode)
            : null;

        $sections = $this->chart
            ? Fdi::sections($this->chart->dentition)
            : [];

        return [
            'catalog' => $catalog,
            'selectedFinding' => $selected,
            'fdiSections' => $sections,
        ];
    }

    public function openInitial(OdontogramService $charts): void
    {
        $dentition = Fdi::defaultForAge($this->patient->age);
        $this->chart = $charts->openInitial($this->patient, $dentition);
        $this->refreshChart();
        session()->flash('status', 'Odontograma inicial abierto.');
    }

    public function evolve(OdontogramService $charts): void
    {
        if ($this->chart === null) {
            return;
        }

        $this->chart = $charts->evolve($this->chart);
        $this->resetMarking();
        $this->refreshChart();
        session()->flash('status', 'Nueva evolución abierta.');
    }

    public function pickFinding(string $code): void
    {
        $this->findingCode = $code;
        $this->reset('tooth', 'toothTo', 'arch', 'surfaces', 'condition', 'abbreviation');
    }

    public function pickTooth(int $number): void
    {
        if ($this->chart === null || $this->findingCode === null) {
            return;
        }

        if ($this->tooth === null) {
            $this->tooth = $number;

            return;
        }

        if ($this->needsSecondTooth() && $this->toothTo === null && $number !== $this->tooth) {
            $this->toothTo = $number;
        }
    }

    public function toggleSurface(string $surface): void
    {
        $surface = strtoupper($surface);

        if (in_array($surface, $this->surfaces, true)) {
            $this->surfaces = array_values(array_filter($this->surfaces, fn (string $s) => $s !== $surface));
        } else {
            $this->surfaces[] = $surface;
        }
    }

    public function applyMarking(OdontogramService $charts): void
    {
        if ($this->chart === null || $this->findingCode === null) {
            return;
        }

        $payload = ['finding_code' => $this->findingCode];

        if ($this->needsArch()) {
            $payload['arch'] = $this->arch ?? 'upper';
        } else {
            $payload['tooth'] = $this->tooth;
            if ($this->needsSecondTooth()) {
                $payload['tooth_to'] = $this->toothTo;
            }
        }

        if ($this->needsSurfaces()) {
            $payload['surfaces'] = $this->surfaces;
        }

        if ($this->needsCondition()) {
            $payload['condition'] = FindingCondition::from($this->condition ?? FindingCondition::Bad->value);
        }

        if ($this->abbreviation !== null && $this->abbreviation !== '') {
            $payload['abbreviation'] = $this->abbreviation;
        }

        $charts->recordFinding($this->chart, $payload);
        $this->resetMarking();
        $this->refreshChart();
        session()->flash('status', 'Hallazgo registrado.');
    }

    public function openVoid(int $findingId): void
    {
        $this->voidFindingId = $findingId;
        $this->voidReason = '';
    }

    public function confirmVoid(OdontogramService $charts): void
    {
        if ($this->voidFindingId === null) {
            return;
        }

        $finding = OdontogramFinding::query()
            ->where('odontogram_id', $this->chart?->id)
            ->findOrFail($this->voidFindingId);

        $charts->voidFinding($finding, $this->voidReason);
        $this->reset('voidFindingId', 'voidReason');
        $this->refreshChart();
        session()->flash('status', 'Hallazgo anulado.');
    }

    public function resetMarking(): void
    {
        $this->reset('findingCode', 'tooth', 'toothTo', 'arch', 'surfaces', 'condition', 'abbreviation');
    }

    public function needsArch(): bool
    {
        $f = $this->selectedFinding();

        return $f !== null && str_contains($f->marking_type, 'arcada');
    }

    public function needsSurfaces(): bool
    {
        $f = $this->selectedFinding();

        return $f !== null && str_contains($f->marking_type, 'cara');
    }

    public function needsSecondTooth(): bool
    {
        $f = $this->selectedFinding();

        return $f !== null && (str_contains($f->marking_type, 'entre_piezas') || str_contains($f->marking_type, 'rango_piezas'));
    }

    public function needsCondition(): bool
    {
        return $this->selectedFinding()?->color_rule === 'azul_bueno_rojo_malo';
    }

    public function needsAbbreviation(): bool
    {
        $abb = $this->selectedFinding()?->abbreviations ?? [];

        return $abb !== [];
    }

    public function selectedFinding(): ?MinsaFinding
    {
        if ($this->findingCode === null) {
            return null;
        }

        return MinsaFinding::query()->find($this->findingCode);
    }

    /**
     * @return list<OdontogramFinding>
     */
    public function findingsForTooth(int $tooth): array
    {
        if ($this->chart === null) {
            return [];
        }

        return $this->chart->findings
            ->filter(fn (OdontogramFinding $f) => $f->tooth === $tooth)
            ->values()
            ->all();
    }
}; ?>

<div>
    <x-page-header
        :title="'Odontograma'"
        :subtitle="$patient->full_name.' · '.$patient->clinical_record_number"
        :back="route('patients.show', $patient)"
    >
        <x-slot:actions>
            @can('viewClinical', $patient)
                <a href="{{ route('patients.budget', $patient) }}" wire:navigate class="btn-outline">Presupuesto</a>
                <a href="{{ route('patients.clinical', $patient) }}" wire:navigate class="btn-outline">Historia clínica</a>
            @endcan
            @if ($chart && auth()->user()?->can('close', $chart))
                <button type="button" wire:click="evolve" wire:confirm="¿Archivar este odontograma y abrir una evolución?" class="btn-outline">Evolucionar</button>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if (session('status'))
        <p class="mb-4 rounded-lg border border-ok/30 bg-ok-50 px-4 py-2 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif

    @if ($chart === null)
        <section class="card p-8 text-center">
            <p class="text-sm text-mute">Sin odontograma vigente para este paciente.</p>
            @can('create', App\Models\Odontogram::class)
                <button type="button" wire:click="openInitial" class="btn-primary mt-4">Abrir odontograma inicial</button>
                <p class="mt-2 text-xs text-mute">Dentición sugerida: {{ Fdi::defaultForAge($patient->age)->label() }}</p>
            @endcan
        </section>
    @else
        <div class="mb-3 flex flex-wrap gap-3 text-xs text-mute">
            <span>Versión {{ $chart->version }}</span>
            <span>{{ $chart->type->label() }}</span>
            <span>{{ $chart->dentition->label() }}</span>
            <span>Fecha {{ $chart->recorded_on?->format('d/m/Y') }}</span>
        </div>

        <div class="grid gap-4 xl:grid-cols-[1fr_320px]">
            <section class="card p-4" aria-label="Lienzo FDI">
                @foreach ($fdiSections as $section)
                    <p class="mb-2 text-center text-[11px] font-semibold uppercase tracking-wide text-mute">{{ $section['label'] }}</p>
                    <div class="mb-4 flex flex-wrap justify-center gap-1">
                        @foreach ($section['teeth'] as $n)
                            @php($marks = $this->findingsForTooth($n))
                            <button
                                type="button"
                                wire:click="pickTooth({{ $n }})"
                                data-testid="pieza-{{ $n }}"
                                @class([
                                    'odontogram-tooth relative flex h-12 w-10 flex-col items-center justify-center rounded border text-[11px] font-semibold transition',
                                    'ring-2 ring-accent' => $tooth === $n || $toothTo === $n,
                                    'border-line bg-surface text-ink hover:border-accent' => $tooth !== $n && $toothTo !== $n,
                                ])
                                aria-label="Pieza {{ $n }}"
                            >
                                @if ($marks !== [])
                                    <span class="absolute -top-1 left-0 right-0 flex justify-center gap-px text-[9px] leading-none">
                                        @foreach ($marks as $mark)
                                            <span @class([
                                                'rounded px-0.5 border',
                                                'text-[var(--odonto-blue)] border-[var(--odonto-blue)]' => $mark->condition === App\Enums\FindingCondition::Good,
                                                'text-[var(--odonto-red)] border-[var(--odonto-red)]' => $mark->condition === App\Enums\FindingCondition::Bad,
                                            ])>{{ $mark->abbreviation ?: $mark->catalog?->abbreviations[0] ?? '•' }}</span>
                                        @endforeach
                                    </span>
                                @endif
                                <span>{{ $n }}</span>
                            </button>
                        @endforeach
                    </div>
                @endforeach

                @if ($findingCode)
                    <div class="mt-4 rounded-lg border border-line bg-surface-2 p-3 text-sm">
                        <p class="font-medium text-ink">{{ $selectedFinding?->name }}</p>
                        @if ($this->needsArch())
                            <div class="mt-2 flex gap-2">
                                <button type="button" wire:click="$set('arch', 'upper')" @class(['btn-outline text-xs', 'ring-2 ring-accent' => $arch === 'upper'])>Arcada superior</button>
                                <button type="button" wire:click="$set('arch', 'lower')" @class(['btn-outline text-xs', 'ring-2 ring-accent' => $arch === 'lower'])>Arcada inferior</button>
                            </div>
                        @elseif ($this->needsSurfaces())
                            <p class="mt-2 text-xs text-mute">Pieza {{ $tooth ?? '—' }} · elige caras</p>
                            <div class="mt-1 flex flex-wrap gap-1">
                                @foreach (['M', 'D', 'V', 'L', 'O'] as $face)
                                    <button type="button" wire:click="toggleSurface('{{ $face }}')" @class([
                                        'rounded border px-2 py-1 text-xs',
                                        'border-accent bg-accent-50' => in_array($face, $surfaces, true),
                                        'border-line' => ! in_array($face, $surfaces, true),
                                    ])>{{ $face }}</button>
                                @endforeach
                            </div>
                        @elseif ($this->needsSecondTooth())
                            <p class="mt-2 text-xs text-mute">
                                @if ($tooth === null)
                                    Elige la primera pieza en el lienzo.
                                @elseif ($toothTo === null)
                                    Primera: {{ $tooth }} — elige la segunda pieza.
                                @else
                                    Rango {{ $tooth }} – {{ $toothTo }}
                                @endif
                            </p>
                        @else
                            <p class="mt-2 text-xs text-mute">Pieza seleccionada: {{ $tooth ?? 'elige una en el lienzo' }}</p>
                        @endif

                        @if ($this->needsCondition())
                            <div class="mt-2 flex gap-2">
                                <button type="button" wire:click="$set('condition', 'good')" @class(['btn-outline text-xs', 'ring-2 ring-[var(--odonto-blue)]' => $condition === 'good'])>Azul (bueno)</button>
                                <button type="button" wire:click="$set('condition', 'bad')" @class(['btn-outline text-xs', 'ring-2 ring-[var(--odonto-red)]' => $condition === 'bad'])>Rojo (malo)</button>
                            </div>
                        @endif

                        @if ($this->needsAbbreviation())
                            <select wire:model="abbreviation" class="input mt-2 w-full text-sm">
                                <option value="">Sigla…</option>
                                @foreach ($selectedFinding?->abbreviations ?? [] as $sigla)
                                    <option value="{{ $sigla }}">{{ $sigla }}</option>
                                @endforeach
                            </select>
                        @endif

                        <div class="mt-3 flex gap-2">
                            <button type="button" wire:click="applyMarking" class="btn-primary text-sm" @disabled(! auth()->user()?->can('update', $chart))>Registrar hallazgo</button>
                            <button type="button" wire:click="resetMarking" class="btn-outline text-sm">Cancelar</button>
                        </div>
                    </div>
                @endif
            </section>

            <aside class="card flex flex-col p-4">
                <h2 class="text-sm font-semibold uppercase tracking-wide text-mute">Catálogo MINSA</h2>
                <input type="search" wire:model.live.debounce.300ms="catalogSearch" class="input mt-2 w-full text-sm" placeholder="Buscar hallazgo…" />
                <ul class="mt-2 flex-1 space-y-1 overflow-y-auto text-sm" style="max-height: 28rem">
                    @foreach ($catalog as $item)
                        <li>
                            <button type="button" wire:click="pickFinding('{{ $item->code }}')" @class([
                                'w-full rounded-lg px-2 py-1.5 text-left hover:bg-accent-50',
                                'bg-accent-50 ring-1 ring-accent' => $findingCode === $item->code,
                            ])>
                                <span class="block font-medium text-ink">{{ $item->name }}</span>
                                <span class="text-[11px] text-mute">{{ $item->numeral }}</span>
                            </button>
                        </li>
                    @endforeach
                </ul>
                <p class="mt-2 text-[11px] text-mute">Colores oficiales: azul #1C4FD1 · rojo #C0271F</p>
            </aside>
        </div>

        <section class="card mt-4 p-4">
            <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-mute">Hallazgos vigentes</h2>
            <ul class="space-y-2 text-sm">
                @forelse ($chart->findings as $finding)
                    <li class="flex flex-wrap items-start justify-between gap-2 border-b border-line py-2 last:border-0" wire:key="finding-{{ $finding->id }}">
                        <div>
                            <span @class([
                                'font-medium',
                                'text-[var(--odonto-blue)]' => $finding->condition === App\Enums\FindingCondition::Good,
                                'text-[var(--odonto-red)]' => $finding->condition === App\Enums\FindingCondition::Bad,
                            ])>{{ $finding->catalog?->name ?? $finding->finding_code }}</span>
                            <span class="text-mute">
                                @if ($finding->arch)
                                    · arcada {{ $finding->arch === 'upper' ? 'superior' : 'inferior' }}
                                @elseif ($finding->tooth)
                                    · pieza {{ $finding->tooth }}
                                    @if ($finding->tooth_to) – {{ $finding->tooth_to }} @endif
                                    @if ($finding->surfaces) ({{ implode(',', $finding->surfaces) }}) @endif
                                @endif
                            </span>
                        </div>
                        @can('voidFinding', $finding)
                            <button type="button" wire:click="openVoid({{ $finding->id }})" class="text-xs text-danger hover:underline">Anular</button>
                        @endcan
                    </li>
                @empty
                    <li class="text-mute">Sin hallazgos registrados.</li>
                @endforelse
            </ul>
        </section>
    @endif

    @if ($voidFindingId !== null)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-ink/40 p-4" role="dialog" aria-modal="true">
            <div class="card w-full max-w-md p-5">
                <h3 class="font-semibold text-ink">Anular hallazgo</h3>
                <p class="mt-1 text-sm text-mute">El registro queda en el historial; escribe el motivo (mín. 3 caracteres).</p>
                <textarea wire:model="voidReason" rows="3" class="input mt-3 w-full"></textarea>
                <div class="mt-3 flex gap-2">
                    <button type="button" wire:click="confirmVoid" class="btn-primary" @disabled(strlen(trim($voidReason)) < 3)>Confirmar</button>
                    <button type="button" wire:click="$set('voidFindingId', null)" class="btn-outline">Cancelar</button>
                </div>
            </div>
        </div>
    @endif
</div>

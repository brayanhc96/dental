<?php

use App\Enums\Dentition;
use App\Enums\FindingCondition;
use App\Enums\OdontogramType;
use App\Models\MinsaFinding;
use App\Models\Odontogram;
use App\Models\OdontogramFinding;
use App\Models\Patient;
use App\Services\OdontogramService;
use App\Services\PriceResolver;
use App\Support\Fdi;
use App\Support\OdontogramBudgetPreview;
use App\Support\OdontogramCanvas;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    #[Locked]
    public Patient $patient;

    #[Locked]
    public ?Odontogram $chart = null;

    /** Vista del selector de dentición; null usa la del odontograma. Solo cambia las filas que se dibujan. */
    public ?string $view = null;

    /** Pestaña de la ficha: odontograma, presupuesto, evolucion o historial. */
    public string $tab = 'odontograma';

    /** Versión mostrada; null = la vigente. Las anteriores son solo lectura. */
    public ?int $versionId = null;

    public string $specifications = '';

    public string $observations = '';

    public bool $notesSaved = false;

    public string $catalogSearch = '';

    /** Filtro del catálogo: tooth (pieza), surface (caras), multi (varias piezas) o all. */
    public string $group = 'tooth';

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

    /** @var array<string, MinsaFinding|null> */
    private array $catalogCache = [];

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
        }

        $this->fillNotes($this->chart);
    }

    public function with(): array
    {
        $shown = $this->shown();
        $findings = $shown
            ? $shown->findings()->whereNull('voided_at')->with('catalog')->orderBy('id')->get()
            : collect();

        $paint = OdontogramCanvas::paint($findings);
        $budgetLines = OdontogramBudgetPreview::lines(
            $findings,
            $this->patient->clinic_id,
            app(PriceResolver::class),
        );

        return [
            'shown' => $shown,
            'readOnly' => $this->isReadOnly(),
            'versions' => $this->versions(),
            'alerts' => $this->patient->medicalAlerts(),
            'rows' => OdontogramCanvas::rows($this->dentition(), $paint['spans']),
            'views' => $this->views(),
            'activeView' => $this->dentition()->value,
            'paint' => $paint['teeth'],
            'findings' => $findings,
            'summary' => $this->summary($findings),
            'groups' => $this->groups($findings),
            'toothFindings' => $this->tooth !== null
                ? $findings->filter(fn (OdontogramFinding $f) => $f->tooth === $this->tooth || $f->tooth_to === $this->tooth)->values()
                : collect(),
            'catalog' => $this->catalog(),
            'selectedFinding' => $this->catalogItem($this->findingCode),
            'missing' => $this->missing(),
            'ready' => $this->isReady(),
            'needs' => [
                'arch' => $this->needsArch(),
                'surfaces' => $this->needsSurfaces(),
                'second' => $this->needsSecondTooth(),
                'condition' => $this->needsCondition(),
            ],
            'candidates' => $this->candidates(),
            'toothArch' => $this->tooth !== null ? OdontogramCanvas::archOf($this->tooth) : null,
            'toothLabel' => $this->tooth !== null ? OdontogramCanvas::describe($this->tooth) : null,
            'budgetLines' => $budgetLines,
            'budgetTotal' => OdontogramBudgetPreview::total($budgetLines),
        ];
    }

    public function openInitial(OdontogramService $charts): void
    {
        $this->chart = $charts->openInitial($this->patient, Fdi::defaultForAge($this->patient->age));
        $this->refreshChart();
        session()->flash('status', 'Odontograma inicial abierto.');
    }

    public function evolve(OdontogramService $charts): void
    {
        if ($this->chart === null) {
            return;
        }

        $this->chart = $charts->evolve($this->chart);
        $this->closeTooth();
        $this->versionId = null;
        $this->refreshChart();
        session()->flash('status', 'Nueva evolución abierta.');
    }

    public function setTab(string $tab): void
    {
        if (in_array($tab, ['odontograma', 'presupuesto', 'evolucion', 'historial'], true)) {
            $this->tab = $tab;
        }
    }

    /** Cambia la versión mostrada. Las anteriores se ven en solo lectura. */
    public function setVersion(string $id): void
    {
        $chart = $this->patient->odontograms()->find((int) $id);

        if ($chart === null) {
            return;
        }

        $this->closeTooth();
        $this->view = null;
        $this->versionId = $chart->id === $this->chart?->id ? null : $chart->id;
        $this->fillNotes($chart);
        $this->notesSaved = false;
    }

    /** Toca una pieza: la selecciona, o elige la segunda pieza de un hallazgo de rango o entre piezas. */
    public function pickTooth(int $number): void
    {
        if ($this->chart === null || $this->isReadOnly()) {
            return;
        }

        if ($this->findingCode !== null && $this->tooth !== null && $this->toothTo === null
            && $number !== $this->tooth && $this->needsSecondTooth()) {
            $this->toothTo = $number;
            $this->autoSave();

            return;
        }

        if ($this->tooth === $number && $this->toothTo === null) {
            if ($this->findingCode === null) {
                $this->closeTooth();
            }

            return;
        }

        $this->tooth = $number;
        $this->toothTo = null;
        $this->surfaces = [];

        if ($this->findingCode === null) {
            $this->group = 'tooth';
        }

        if (! $this->needsArch()) {
            $this->autoSave();
        }
    }

    /** Toca una cara: la añade al hallazgo de caras en curso o inicia uno nuevo de caras. */
    public function pickFace(int $number, string $face): void
    {
        $face = strtoupper($face);

        if ($this->chart === null || $this->isReadOnly() || ! in_array($face, ['V', 'L', 'M', 'D', 'O'], true)) {
            return;
        }

        if ($this->tooth !== $number || $this->toothTo !== null) {
            $this->tooth = $number;
            $this->toothTo = null;
            $this->surfaces = [];
        }

        if ($this->findingCode !== null && $this->needsSurfaces()) {
            $this->toggleSurface($face);

            return;
        }

        if ($this->findingCode === null && $this->surfaces !== []) {
            $this->toggleSurface($face);
            $this->group = 'surface';

            return;
        }

        $this->findingCode = null;
        $this->condition = null;
        $this->abbreviation = null;
        $this->arch = null;
        $this->surfaces = [$face];
        $this->group = 'surface';
    }

    public function pickFinding(string $code): void
    {
        $item = $this->catalogItem($code);

        if ($this->chart === null || $this->isReadOnly() || $item === null) {
            return;
        }

        $this->findingCode = $code;
        $this->condition = null;
        $this->arch = null;
        $this->abbreviation = count($item->abbreviations ?? []) === 1 ? $item->abbreviations[0] : null;

        if (! $this->needsSurfaces()) {
            $this->surfaces = [];
        }

        if (! $this->needsSecondTooth()) {
            $this->toothTo = null;
        }

        $this->autoSave();
    }

    public function pickArch(string $arch): void
    {
        if ($this->isReadOnly() || ! in_array($arch, ['upper', 'lower'], true)) {
            return;
        }

        $this->arch = $arch;
        $this->autoSave();
    }

    public function setCondition(string $condition): void
    {
        if (in_array($condition, [FindingCondition::Good->value, FindingCondition::Bad->value], true)) {
            $this->condition = $condition;
            $this->autoSave();
        }
    }

    public function setAbbreviation(string $abbreviation): void
    {
        $item = $this->catalogItem($this->findingCode);

        if ($item !== null && in_array($abbreviation, $item->abbreviations ?? [], true)) {
            $this->abbreviation = $abbreviation;
            $this->autoSave();
        }
    }

    public function setGroup(string $group): void
    {
        if (in_array($group, ['tooth', 'surface', 'multi', 'all'], true)) {
            $this->group = $group;
        }
    }

    public function setView(string $view): void
    {
        if (in_array($view, $this->views(), true)) {
            $this->view = $view;
        }
    }

    public function toggleSurface(string $surface): void
    {
        $surface = strtoupper($surface);

        if (! in_array($surface, ['V', 'L', 'M', 'D', 'O'], true)) {
            return;
        }

        $selected = in_array($surface, $this->surfaces, true)
            ? array_filter($this->surfaces, fn (string $s) => $s !== $surface)
            : [...$this->surfaces, $surface];

        $this->surfaces = array_values(array_intersect(['V', 'L', 'M', 'D', 'O'], $selected));
        $this->autoSave();
    }

    public function applyMarking(OdontogramService $charts): void
    {
        $this->resetErrorBag('marking');

        if ($this->chart === null || $this->isReadOnly() || ! $this->isReady()) {
            return;
        }

        if ((int) $this->chart->patient_id !== (int) $this->patient->id) {
            abort(403);
        }

        $payload = ['finding_code' => $this->findingCode];

        if ($this->needsArch()) {
            $payload['arch'] = $this->arch;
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
            $payload['condition'] = FindingCondition::from($this->condition);
        }

        if ($this->abbreviation !== null && $this->abbreviation !== '') {
            $payload['abbreviation'] = $this->abbreviation;
        }

        try {
            $charts->recordFinding($this->chart, $payload);
        } catch (ValidationException $exception) {
            $this->addError('marking', $exception->validator->errors()->first() ?? 'No se pudo registrar el hallazgo.');

            return;
        }

        $this->resetMarking();
        $this->refreshChart();
        session()->flash('status', 'Hallazgo registrado.');
    }

    /** Autoguardado de especificaciones y observaciones del odontograma vigente. */
    public function updatedSpecifications(): void
    {
        $this->saveNotes(app(OdontogramService::class));
    }

    public function updatedObservations(): void
    {
        $this->saveNotes(app(OdontogramService::class));
    }

    public function saveNotes(OdontogramService $charts): void
    {
        if ($this->chart === null || $this->isReadOnly()) {
            return;
        }

        $this->resetErrorBag('notes');

        try {
            $charts->saveNotes($this->chart, $this->specifications, $this->observations);
        } catch (ValidationException $exception) {
            $this->addError('notes', $exception->validator->errors()->first() ?? 'No se pudieron guardar las notas.');

            return;
        }

        $this->notesSaved = true;
    }

    /** Deja la pieza seleccionada y quita el hallazgo en curso. */
    public function resetMarking(): void
    {
        $this->reset('findingCode', 'toothTo', 'arch', 'surfaces', 'condition', 'abbreviation');
        $this->group = 'tooth';
        $this->resetErrorBag('marking');
    }

    public function closeTooth(): void
    {
        $this->resetMarking();
        $this->tooth = null;
    }

    public function openVoid(int $findingId): void
    {
        if ($this->isReadOnly()) {
            return;
        }

        $this->voidFindingId = $findingId;
        $this->voidReason = '';
    }

    public function confirmVoid(OdontogramService $charts): void
    {
        if ($this->voidFindingId === null || $this->isReadOnly()) {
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

    public function needsArch(): bool
    {
        return $this->markingContains('arcada');
    }

    public function needsSurfaces(): bool
    {
        return $this->markingContains('cara');
    }

    public function needsSecondTooth(): bool
    {
        return $this->markingContains('entre_piezas') || $this->markingContains('rango_piezas');
    }

    public function needsCondition(): bool
    {
        return $this->catalogItem($this->findingCode)?->color_rule === 'azul_bueno_rojo_malo';
    }

    private function markingContains(string $fragment): bool
    {
        $item = $this->catalogItem($this->findingCode);

        return $item !== null && str_contains($item->marking_type, $fragment);
    }

    /** Odontograma que se muestra: la versión elegida o la vigente. */
    private function shown(): ?Odontogram
    {
        if ($this->versionId === null) {
            return $this->chart;
        }

        return $this->patient->odontograms()->find($this->versionId) ?? $this->chart;
    }

    /** Solo lectura cuando se mira una versión anterior a la vigente. */
    private function isReadOnly(): bool
    {
        return $this->versionId !== null && $this->versionId !== $this->chart?->id;
    }

    private function fillNotes(?Odontogram $chart): void
    {
        $this->specifications = (string) $chart?->specifications;
        $this->observations = (string) $chart?->observations;
    }

    /** Dentición que se dibuja: la vista elegida si el odontograma la admite; si no, la suya. */
    private function dentition(): Dentition
    {
        if ($this->view !== null && in_array($this->view, $this->views(), true)) {
            return Dentition::from($this->view);
        }

        return $this->shown()?->dentition ?? Fdi::defaultForAge($this->patient->age);
    }

    /** Vistas admitidas: un odontograma permanente o temporal solo muestra la suya; el mixto, las tres. */
    private function views(): array
    {
        return match ($this->shown()?->dentition) {
            Dentition::Adult => ['adult'],
            Dentition::Child => ['child'],
            default => ['mixed', 'adult', 'child'],
        };
    }

    /** @return list<array{id: int, label: string}> */
    private function versions(): array
    {
        return $this->patient->odontograms()
            ->orderBy('version')
            ->get()
            ->map(fn (Odontogram $chart) => [
                'id' => $chart->id,
                'label' => ($chart->type === OdontogramType::Initial
                    ? 'Inicial'
                    : 'Evolución '.($chart->version - 1))
                    .' · '.$chart->recorded_on?->format('d/m/Y'),
            ])
            ->values()
            ->all();
    }

    /** @return array{caries: int, ausentes: int, restauraciones: int, rojos: int} */
    private function summary(Collection $findings): array
    {
        $count = fn (array $codes): int => $findings->whereIn('finding_code', $codes)->count();

        return [
            'caries' => $count(['lesion_caries']),
            'ausentes' => $count(['pieza_ausente']),
            'restauraciones' => $count(['restauracion_definitiva', 'restauracion_temporal']),
            'rojos' => $findings->filter(fn (OdontogramFinding $f) => $f->condition === FindingCondition::Bad)->count(),
        ];
    }

    /**
     * Hallazgos agrupados por pieza, o por arcada si son de arcada, en el orden en que se registraron.
     *
     * @return Collection<int, array{title: string, detail: ?string, tooth: ?int, findings: Collection<int, OdontogramFinding>}>
     */
    private function groups(Collection $findings): Collection
    {
        return $findings
            ->groupBy(fn (OdontogramFinding $f) => $f->tooth !== null ? 'p'.$f->tooth : 'a'.$f->arch)
            ->map(function (Collection $items): array {
                /** @var OdontogramFinding $first */
                $first = $items->first();

                return [
                    'title' => $first->tooth !== null
                        ? 'Pieza '.$first->tooth
                        : 'Arcada '.($first->arch === 'upper' ? 'superior' : 'inferior'),
                    'detail' => $first->tooth !== null ? OdontogramCanvas::describe($first->tooth) : null,
                    'tooth' => $first->tooth,
                    'findings' => $items,
                ];
            })
            ->values();
    }

    private function catalogItem(?string $code): ?MinsaFinding
    {
        if ($code === null) {
            return null;
        }

        if (! array_key_exists($code, $this->catalogCache)) {
            $this->catalogCache[$code] = MinsaFinding::query()->where('is_active', true)->find($code);
        }

        return $this->catalogCache[$code];
    }

    /** @return Collection<int, MinsaFinding> */
    private function catalog(): Collection
    {
        $term = '%'.mb_strtolower(trim($this->catalogSearch)).'%';

        return MinsaFinding::query()
            ->where('is_active', true)
            ->when($this->group === 'tooth', fn ($q) => $q
                ->where('marking_type', 'not like', '%cara%')
                ->where('marking_type', 'not like', '%entre_piezas%')
                ->where('marking_type', 'not like', '%rango_piezas%')
                ->where('marking_type', 'not like', '%arcada%'))
            ->when($this->group === 'surface', fn ($q) => $q->where('marking_type', 'like', '%cara%'))
            ->when($this->group === 'multi', fn ($q) => $q->where(fn ($w) => $w
                ->where('marking_type', 'like', '%entre_piezas%')
                ->orWhere('marking_type', 'like', '%rango_piezas%')
                ->orWhere('marking_type', 'like', '%arcada%')))
            ->when(trim($this->catalogSearch) !== '', fn ($q) => $q->where(fn ($w) => $w
                ->whereRaw('LOWER(name) like ?', [$term])
                ->orWhereRaw('LOWER(code) like ?', [$term])))
            ->orderBy('sort_order')
            ->limit(60)
            ->get();
    }

    /** @return list<string> */
    private function missing(): array
    {
        $item = $this->catalogItem($this->findingCode);

        if ($item === null) {
            return [];
        }

        $missing = [];

        if ($this->needsArch()) {
            if ($this->arch === null) {
                $missing[] = 'la arcada';
            }
        } elseif ($this->tooth === null) {
            $missing[] = 'la pieza';
        }

        if ($this->needsSecondTooth() && $this->toothTo === null) {
            $missing[] = 'la segunda pieza';
        }

        if ($this->needsSurfaces() && $this->surfaces === []) {
            $missing[] = 'al menos una cara';
        }

        if ($this->needsCondition() && $this->condition === null) {
            $missing[] = 'el estado (azul o rojo)';
        }

        if (count($item->abbreviations ?? []) > 1 && $this->abbreviation === null) {
            $missing[] = 'la sigla';
        }

        return $missing;
    }

    private function isReady(): bool
    {
        return $this->catalogItem($this->findingCode) !== null && $this->missing() === [];
    }

    /** Guarda sin más pasos cuando el hallazgo ya está completo y no pide caras ni color. */
    private function autoSave(): void
    {
        if ($this->needsCondition() || $this->needsSurfaces() || ! $this->isReady()) {
            return;
        }

        $this->applyMarking(app(OdontogramService::class));
    }

    /**
     * Piezas de la misma arcada y tipo (permanente o temporal) donde puede ir el segundo extremo.
     *
     * @return list<int>
     */
    private function candidates(): array
    {
        if ($this->tooth === null || $this->toothTo !== null || ! $this->needsSecondTooth()) {
            return [];
        }

        $arch = OdontogramCanvas::archOf($this->tooth);
        $deciduous = OdontogramCanvas::isDeciduous($this->tooth);

        return collect(Fdi::sections($this->dentition()))
            ->flatMap(fn (array $section) => $section['teeth'])
            ->filter(fn (int $n) => $n !== $this->tooth
                && OdontogramCanvas::archOf($n) === $arch
                && OdontogramCanvas::isDeciduous($n) === $deciduous)
            ->values()
            ->all();
    }
}; ?>

<div>
    <header class="odo-head sticky top-0 z-20 mb-4 rounded-xl border border-line bg-card px-4 py-3 shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                    <a href="{{ route('patients.show', $patient) }}" wire:navigate class="text-xs text-mute hover:text-ink">&larr; Ficha</a>
                    <h1 class="truncate text-lg font-extrabold leading-tight text-ink">{{ $patient->full_name }}</h1>
                    @if ($patient->age !== null)
                        <span class="text-sm text-mute">{{ $patient->age }} años</span>
                    @endif
                    <span class="text-xs text-mute">HC {{ $patient->clinical_record_number }}</span>
                    @if ($patient->document_number)
                        <span class="text-xs text-mute">{{ $patient->document_type->label() }} {{ $patient->document_number }}</span>
                    @endif
                </div>

                @if ($alerts !== [])
                    <ul class="mt-2 flex flex-wrap gap-1.5" aria-label="Alertas clínicas">
                        @foreach ($alerts as $alert)
                            <li class="rounded-full bg-danger-50 px-2.5 py-0.5 text-[11px] font-semibold text-danger">{{ $alert }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @if ($chart !== null)
                    <label for="odo-version" class="sr-only">Versión del odontograma</label>
                    <select id="odo-version" class="field h-9 py-0 text-sm" wire:change="setVersion($event.target.value)">
                        @foreach ($versions as $version)
                            <option value="{{ $version['id'] }}" @selected($shown?->id === $version['id'])>{{ $version['label'] }}</option>
                        @endforeach
                    </select>
                @endif

                @can('viewClinical', $patient)
                    <a href="{{ route('patients.clinical', $patient) }}" wire:navigate class="btn-outline text-sm">Historia clínica</a>
                @endcan
                <button type="button" class="btn-outline text-sm" disabled title="Disponible próximamente">Imprimir MINSA</button>
                @if ($chart && auth()->user()?->can('close', $chart))
                    <button type="button" wire:click="evolve" wire:confirm="¿Archivar este odontograma y abrir una evolución?" class="btn-primary text-sm">Nueva evolución</button>
                @endif
            </div>
        </div>
    </header>

    @if (session('status'))
        <p class="mb-4 rounded-lg border border-ok/30 bg-ok-50 px-4 py-2 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif

    <nav class="mb-4 overflow-x-auto" aria-label="Secciones de la ficha odontológica">
        <div class="inline-flex gap-1 rounded-xl border border-line bg-card p-1" role="tablist">
            @foreach (['odontograma' => 'Odontograma', 'presupuesto' => 'Presupuesto', 'evolucion' => 'Evolución', 'historial' => 'Historial'] as $key => $label)
                <button
                    type="button"
                    role="tab"
                    id="odo-tab-{{ $key }}"
                    aria-controls="odo-panel-{{ $key }}"
                    aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                    wire:click="setTab('{{ $key }}')"
                    @class([
                        'whitespace-nowrap rounded-lg px-4 py-2 text-sm font-semibold transition',
                        'bg-primary text-white' => $tab === $key,
                        'text-ink-2 hover:bg-accent-50' => $tab !== $key,
                    ])
                >{{ $label }}</button>
            @endforeach
        </div>
    </nav>

    <div role="tabpanel" id="odo-panel-{{ $tab }}" aria-labelledby="odo-tab-{{ $tab }}">
        @if ($tab === 'presupuesto')
            <section class="card p-4 md:p-6" aria-labelledby="odo-budget-title">
                <header class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="text-[11px] font-semibold uppercase tracking-wider text-mute">Borrador</p>
                        <h2 id="odo-budget-title" class="text-base font-bold text-ink">Presupuesto sugerido</h2>
                        <p class="mt-1 max-w-xl text-sm text-mute">Se arma con los hallazgos en rojo del odontograma vigente. Los precios salen del catálogo de servicios (lista Normal).</p>
                    </div>
                    @if ($budgetTotal !== null)
                        <p class="text-right">
                            <span class="block text-xs text-mute">Total referencial</span>
                            <span class="text-xl font-bold text-ink" data-testid="presupuesto-total">S/ {{ number_format($budgetTotal, 2, '.', '') }}</span>
                        </p>
                    @endif
                </header>

                @if ($chart === null)
                    <p class="mt-6 text-sm text-mute">Abre un odontograma para ver sugerencias de tratamiento.</p>
                @elseif ($budgetLines === [])
                    <p class="mt-6 text-sm text-mute" data-testid="presupuesto-vacio">Sin hallazgos pendientes en rojo. Marca caries, fracturas u otros hallazgos patológicos en el odontograma.</p>
                @else
                    <ul class="mt-4 divide-y divide-line rounded-lg border border-line" data-testid="presupuesto-lineas">
                        @foreach ($budgetLines as $line)
                            <li class="flex flex-wrap items-start justify-between gap-3 px-4 py-3" wire:key="budget-{{ $loop->index }}">
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-ink">{{ $line['label'] }}</p>
                                    <p class="text-xs text-mute">{{ $line['detail'] }}</p>
                                </div>
                                <p class="shrink-0 text-sm font-semibold text-ink">
                                    @if ($line['amount'] !== null)
                                        {{ $line['amount'] }}
                                    @else
                                        <span class="text-mute">Precio por definir</span>
                                    @endif
                                </p>
                            </li>
                        @endforeach
                    </ul>
                    <p class="mt-3 text-xs text-mute">Versión formal del presupuesto (aceptación, descuentos y PDF) llegará en F1-18.</p>
                @endif
            </section>
        @elseif ($tab !== 'odontograma')
            @php
                $pending = [
                    'evolucion' => ['Evolución', 'La nota del día con CIE-10, los procedimientos realizados y la firma del odontólogo.'],
                    'historial' => ['Historial', 'La línea de tiempo de las versiones y la comparación entre la inicial y la actual.'],
                ];
            @endphp
            <section class="card p-8 text-center">
                <p class="text-base font-semibold text-ink">{{ $pending[$tab][0] }}</p>
                <p class="mx-auto mt-1 max-w-md text-sm text-mute">{{ $pending[$tab][1] }} Disponible próximamente.</p>
            </section>
        @elseif ($chart === null)
            <section class="card p-8 text-center">
                <p class="text-sm text-mute">Sin odontograma vigente para este paciente.</p>
                @can('create', App\Models\Odontogram::class)
                    <button type="button" wire:click="openInitial" class="btn-primary mt-4">Abrir odontograma inicial</button>
                    <p class="mt-2 text-xs text-mute">Dentición sugerida: {{ Fdi::defaultForAge($patient->age)->label() }}</p>
                @endcan
            </section>
        @else
            <div class="grid gap-4 xl:grid-cols-[minmax(0,65fr)_minmax(0,35fr)] xl:items-start">
                <div class="min-w-0 space-y-4">
                    <section class="odo-board rounded-xl border border-line p-4 md:p-5" aria-label="Odontograma">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div class="inline-flex gap-1 rounded-xl border border-line bg-card p-1" role="group" aria-label="Dentición mostrada">
                                @foreach (OdontogramCanvas::VIEWS as $key => $option)
                                    <button
                                        type="button"
                                        wire:click="setView('{{ $key }}')"
                                        aria-pressed="{{ $activeView === $key ? 'true' : 'false' }}"
                                        @disabled(! in_array($key, $views, true))
                                        @class([
                                            'rounded-lg px-3 py-1.5 text-left leading-tight transition disabled:cursor-not-allowed disabled:opacity-40',
                                            'bg-primary text-white' => $activeView === $key,
                                            'text-ink-2 hover:bg-accent-50' => $activeView !== $key,
                                        ])
                                    >
                                        <span class="block text-xs font-semibold">{{ $option['label'] }}</span>
                                        <span class="block text-[10px] opacity-80">{{ $option['range'] }}</span>
                                    </button>
                                @endforeach
                            </div>
                            <p class="text-xs text-mute">{{ $shown->type->label() }} · versión {{ $shown->version }} · {{ $shown->recorded_on?->format('d/m/Y') }}</p>
                        </div>

                        @if ($readOnly)
                            <p class="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-line bg-accent-50 px-3 py-2 text-sm text-ink" role="status">
                                <span>Versión anterior: solo lectura.</span>
                                <button type="button" wire:click="setVersion('{{ $chart->id }}')" class="btn-outline text-xs">Volver a la vigente</button>
                            </p>
                        @endif

                        <p class="odo-caption mt-3 text-center">Derecha del paciente &larr; &middot; &rarr; Izquierda del paciente</p>

                        <div class="odo-scroll mt-3 overflow-x-auto pb-2">
                            <div class="mx-auto w-max">
                                @foreach ($rows as $index => $row)
                                    @if ($index > 0 && $rows[$index - 1]['arch'] !== $row['arch'])
                                        <div class="odo-plane my-4" aria-hidden="true"></div>
                                    @endif

                                    <p class="odo-caption mb-1 mt-3 text-left">{{ $row['label'] }}</p>

                                    <div class="relative flex" style="width: {{ $row['width'] }}px; height: {{ OdontogramCanvas::ROW }}px">
                                        @foreach ($row['cells'] as $cell)
                                            @if ($cell['index'] === $row['half'])
                                                <div class="odo-midline" style="width: {{ OdontogramCanvas::MIDLINE }}px" aria-hidden="true"></div>
                                            @endif

                                            @php
                                                $info = $paint[$cell['number']] ?? null;
                                                $siglas = $info['siglas'] ?? [];
                                                $count = $info['count'] ?? 0;
                                                $ring = $info['ring'] ?? null;
                                                $picked = $tooth === $cell['number'];
                                            @endphp

                                            <div
                                                class="odo-cell {{ $row['arch'] === 'lower' ? 'flex-col-reverse' : 'flex-col' }}"
                                                style="width: {{ OdontogramCanvas::CELL }}px"
                                                wire:key="cell-{{ $cell['number'] }}"
                                            >
                                                <span class="odo-box{{ $siglas !== [] ? ' has-siglas' : '' }}" aria-hidden="true">
                                                    @foreach ($siglas as $sigla)
                                                        <span class="odo-sigla-{{ $sigla['condition'] }}">{{ $sigla['text'] }}</span>
                                                    @endforeach
                                                </span>

                                                <button
                                                    type="button"
                                                    wire:click="pickTooth({{ $cell['number'] }})"
                                                    data-testid="pieza-{{ $cell['number'] }}"
                                                    aria-pressed="{{ $picked ? 'true' : 'false' }}"
                                                    aria-label="Pieza {{ $cell['number'] }}, {{ $count === 0 ? 'sin hallazgos' : $count.' '.($count === 1 ? 'hallazgo' : 'hallazgos') }}"
                                                    @class([
                                                        'odo-num',
                                                        'is-ring-good' => $ring === 'good',
                                                        'is-ring-bad' => $ring === 'bad',
                                                    ])
                                                >{{ $cell['number'] }}</button>

                                                <x-odontogram.tooth
                                                    :number="$cell['number']"
                                                    :arch="$row['arch']"
                                                    :faces="$info['faces'] ?? []"
                                                    :symbols="$info['symbols'] ?? []"
                                                    :selected="$picked"
                                                    :selected-faces="$picked ? $surfaces : []"
                                                    :candidate="in_array($cell['number'], $candidates, true)"
                                                    :interactive="true"
                                                    :tooth-action="true"
                                                    uid="board"
                                                />
                                            </div>
                                        @endforeach

                                        <svg
                                            class="pointer-events-none absolute left-0 top-0 overflow-visible"
                                            width="{{ $row['width'] }}"
                                            height="{{ OdontogramCanvas::ROW }}"
                                            viewBox="0 0 {{ $row['width'] }} {{ OdontogramCanvas::ROW }}"
                                            aria-hidden="true"
                                        >
                                            @foreach ($row['overlays'] as $overlay)
                                                <x-odontogram.span
                                                    :kind="$overlay['kind']"
                                                    :condition="$overlay['condition']"
                                                    :x="$overlay['x']"
                                                    :x1="$overlay['x1']"
                                                    :x2="$overlay['x2']"
                                                    :y="$overlay['y']"
                                                />
                                            @endforeach
                                        </svg>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        <x-odontogram.legend />
                    </section>

                    <section class="card p-4 md:p-5" aria-labelledby="odo-notes-title">
                        <div class="flex items-center justify-between gap-3">
                            <h2 id="odo-notes-title" class="text-sm font-semibold uppercase tracking-wide text-mute">Especificaciones y observaciones</h2>
                            <span class="text-xs text-mute" aria-live="polite">@if ($notesSaved && ! $readOnly) Guardado @endif</span>
                        </div>
                        <div class="mt-3 grid gap-3 md:grid-cols-2">
                            <div>
                                <label for="odo-specifications" class="field-label">Especificaciones</label>
                                <textarea
                                    id="odo-specifications"
                                    wire:model.live.debounce.800ms="specifications"
                                    rows="3"
                                    maxlength="2000"
                                    class="input mt-1 w-full text-sm"
                                    @disabled($readOnly || ! auth()->user()?->can('update', $chart))
                                ></textarea>
                                <p class="mt-1 text-[11px] text-mute">Lo que no cabe en los recuadros: material, color del metal, fluorosis.</p>
                            </div>
                            <div>
                                <label for="odo-observations" class="field-label">Observaciones</label>
                                <textarea
                                    id="odo-observations"
                                    wire:model.live.debounce.800ms="observations"
                                    rows="3"
                                    maxlength="2000"
                                    class="input mt-1 w-full text-sm"
                                    @disabled($readOnly || ! auth()->user()?->can('update', $chart))
                                ></textarea>
                                <p class="mt-1 text-[11px] text-mute">Hallazgos que no están en la nomenclatura de la NTS 188.</p>
                            </div>
                        </div>
                        @error('notes')
                            <p class="mt-2 text-xs text-danger" role="alert">{{ $message }}</p>
                        @enderror
                    </section>
                </div>

                <aside class="card flex min-w-0 flex-col gap-4 p-4 xl:sticky xl:top-4" aria-labelledby="odo-panel-title">
                    @if ($tooth === null && $surfaces === [] && $findingCode === null)
                        <header>
                            <p class="text-[11px] font-semibold uppercase tracking-wider text-mute">Resumen</p>
                            <h2 id="odo-panel-title" class="text-base font-bold text-ink">Resumen de la boca</h2>
                        </header>

                        <dl class="grid grid-cols-2 gap-2 text-sm">
                            <div class="rounded-lg border border-line p-2.5">
                                <dt class="text-xs text-mute">Caries</dt>
                                <dd class="text-lg font-bold text-ink" data-testid="resumen-caries">{{ $summary['caries'] }}</dd>
                            </div>
                            <div class="rounded-lg border border-line p-2.5">
                                <dt class="text-xs text-mute">Ausentes</dt>
                                <dd class="text-lg font-bold text-ink" data-testid="resumen-ausentes">{{ $summary['ausentes'] }}</dd>
                            </div>
                            <div class="rounded-lg border border-line p-2.5">
                                <dt class="text-xs text-mute">Restauraciones</dt>
                                <dd class="text-lg font-bold text-ink" data-testid="resumen-restauraciones">{{ $summary['restauraciones'] }}</dd>
                            </div>
                            <div class="rounded-lg border border-line p-2.5">
                                <dt class="text-xs text-mute">Pendientes en rojo</dt>
                                <dd @class([
                                    'text-lg font-bold',
                                    'text-[var(--odonto-red)]' => $summary['rojos'] > 0,
                                    'text-ink' => $summary['rojos'] === 0,
                                ]) data-testid="resumen-rojos">{{ $summary['rojos'] }}</dd>
                            </div>
                        </dl>

                        <div class="space-y-3">
                            <p class="field-label">Hallazgos por pieza</p>

                            @forelse ($groups as $group)
                                <section class="space-y-1 border-t border-line pt-2 first:border-t-0 first:pt-0" wire:key="grp-{{ $loop->index }}">
                                    <p class="text-sm font-semibold text-ink">
                                        {{ $group['title'] }}
                                        @if ($group['detail'])
                                            <span class="block text-[11px] font-normal text-mute">{{ $group['detail'] }}</span>
                                        @endif
                                    </p>
                                    <ul class="space-y-1 text-sm">
                                        @foreach ($group['findings'] as $finding)
                                            <li class="flex items-start justify-between gap-2" wire:key="sum-{{ $finding->id }}">
                                                <span @class([
                                                    'font-medium',
                                                    'text-[var(--odonto-blue)]' => $finding->condition->value === 'good',
                                                    'text-[var(--odonto-red)]' => $finding->condition->value === 'bad',
                                                ])>
                                                    {{ $finding->catalog?->name ?? $finding->finding_code }}
                                                    @if ($finding->abbreviation)
                                                        <span class="font-bold text-ink-2">· {{ $finding->abbreviation }}</span>
                                                    @endif
                                                </span>
                                                <span class="flex shrink-0 gap-3">
                                                    @if ($group['tooth'] !== null && ! $readOnly)
                                                        <button type="button" wire:click="pickTooth({{ $group['tooth'] }})" class="text-xs text-accent hover:underline">Editar</button>
                                                    @endif
                                                    @can('voidFinding', $finding)
                                                        <button type="button" wire:click="openVoid({{ $finding->id }})" class="text-xs text-danger hover:underline">Anular</button>
                                                    @endcan
                                                </span>
                                            </li>
                                        @endforeach
                                    </ul>
                                </section>
                            @empty
                                <p class="text-sm text-mute">Toca un diente para empezar.</p>
                            @endforelse
                        </div>

                        <button type="button" wire:click="setTab('presupuesto')" class="btn-primary w-full text-sm" @disabled($summary['rojos'] === 0)>Crear presupuesto</button>
                    @else
                        <header class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-[11px] font-semibold uppercase tracking-wider text-mute">Registro</p>
                                <h2 id="odo-panel-title" class="text-base font-bold text-ink">
                                    @if ($tooth !== null)
                                        Pieza {{ $tooth }}
                                    @elseif ($surfaces !== [])
                                        Caras seleccionadas
                                    @else
                                        Elige una pieza o una cara
                                    @endif
                                </h2>
                                @if ($toothLabel)
                                    <p class="text-xs text-mute">{{ $toothLabel }}</p>
                                @endif
                            </div>
                            <button type="button" wire:click="closeTooth" class="btn-ghost h-9 w-9 shrink-0 p-0" aria-label="Cerrar panel de registro">
                                <i class="ph-duotone ph-x" aria-hidden="true"></i>
                            </button>
                        </header>

                        @if ($tooth !== null)
                            <div class="odo-board mx-auto rounded-lg border border-line p-3">
                                <x-odontogram.tooth
                                    :number="$tooth"
                                    :arch="$toothArch"
                                    :faces="$paint[$tooth]['faces'] ?? []"
                                    :symbols="$paint[$tooth]['symbols'] ?? []"
                                    :selected-faces="$surfaces"
                                    :selected="true"
                                    :interactive="true"
                                    :size="168"
                                    uid="panel"
                                />
                            </div>

                            <div>
                                <p class="field-label">En esta pieza</p>
                                <ul class="mt-1 space-y-1 text-sm">
                                    @forelse ($toothFindings as $finding)
                                        <li class="flex items-center justify-between gap-2" wire:key="tf-{{ $finding->id }}">
                                            <span @class([
                                                'font-medium',
                                                'text-[var(--odonto-blue)]' => $finding->condition->value === 'good',
                                                'text-[var(--odonto-red)]' => $finding->condition->value === 'bad',
                                            ])>{{ $finding->catalog?->name ?? $finding->finding_code }}</span>
                                            @can('voidFinding', $finding)
                                                <button type="button" wire:click="openVoid({{ $finding->id }})" class="text-xs text-danger hover:underline">Anular</button>
                                            @endcan
                                        </li>
                                    @empty
                                        <li class="text-xs text-mute">Sin hallazgos registrados en esta pieza.</li>
                                    @endforelse
                                </ul>
                            </div>
                        @endif

                        @if ($selectedFinding)
                            <div class="space-y-3 rounded-lg border border-line bg-accent-50 p-3">
                                <div>
                                    <p class="text-sm font-semibold text-ink">{{ $selectedFinding->name }}</p>
                                    @if ($selectedFinding->numeral)
                                        <p class="text-[11px] text-mute">NTS 188 · {{ $selectedFinding->numeral }}</p>
                                    @endif
                                    @if ($selectedFinding->location)
                                        <p class="mt-1 text-xs text-mute">Ubicación: {{ $selectedFinding->location }}</p>
                                    @endif
                                </div>

                                @if ($needs['arch'])
                                    <div>
                                        <p class="field-label">Arcada</p>
                                        <div class="mt-1 grid grid-cols-2 gap-2">
                                            <button type="button" wire:click="pickArch('upper')" aria-pressed="{{ $arch === 'upper' ? 'true' : 'false' }}" @class(['btn-outline text-sm', 'ring-2 ring-accent' => $arch === 'upper'])>Superior</button>
                                            <button type="button" wire:click="pickArch('lower')" aria-pressed="{{ $arch === 'lower' ? 'true' : 'false' }}" @class(['btn-outline text-sm', 'ring-2 ring-accent' => $arch === 'lower'])>Inferior</button>
                                        </div>
                                    </div>
                                @endif

                                @if ($needs['second'])
                                    <p class="text-sm text-ink-2">
                                        @if ($tooth === null)
                                            Toca la primera pieza en el dibujo.
                                        @elseif ($toothTo === null)
                                            Pieza {{ $tooth }}: toca la segunda pieza de la misma arcada.
                                        @else
                                            Rango {{ $tooth }} – {{ $toothTo }}
                                            <button type="button" wire:click="$set('toothTo', null)" class="ml-2 text-xs text-accent underline">Cambiar</button>
                                        @endif
                                    </p>
                                @endif

                                @if ($needs['surfaces'])
                                    <div>
                                        <p class="field-label">Caras</p>
                                        <div class="mt-1 flex flex-wrap gap-1.5">
                                            @foreach (OdontogramCanvas::FACE_NAMES as $face => $faceName)
                                                <button
                                                    type="button"
                                                    wire:click="toggleSurface('{{ $face }}')"
                                                    aria-pressed="{{ in_array($face, $surfaces, true) ? 'true' : 'false' }}"
                                                    @class([
                                                        'rounded-md border px-2.5 py-1.5 text-xs font-semibold',
                                                        'border-accent bg-accent text-white' => in_array($face, $surfaces, true),
                                                        'border-line bg-card text-ink-2 hover:border-accent' => ! in_array($face, $surfaces, true),
                                                    ])
                                                >{{ $face }} · {{ $faceName }}</button>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif

                                @if ($needs['condition'])
                                    <div>
                                        <p class="field-label">Estado</p>
                                        <div class="mt-1 grid grid-cols-2 gap-2">
                                            <button type="button" wire:click="setCondition('good')" aria-pressed="{{ $condition === 'good' ? 'true' : 'false' }}" @class(['btn-outline text-sm', 'ring-2 ring-[var(--odonto-blue)]' => $condition === 'good'])>Azul · bueno</button>
                                            <button type="button" wire:click="setCondition('bad')" aria-pressed="{{ $condition === 'bad' ? 'true' : 'false' }}" @class(['btn-outline text-sm', 'ring-2 ring-[var(--odonto-red)]' => $condition === 'bad'])>Rojo · malo</button>
                                        </div>
                                    </div>
                                @endif

                                @if (count($selectedFinding->abbreviations ?? []) > 1)
                                    <div>
                                        <p class="field-label">Sigla</p>
                                        <div class="mt-1 flex flex-wrap gap-1.5">
                                            @foreach ($selectedFinding->abbreviations as $sigla)
                                                <button type="button" wire:click="setAbbreviation('{{ $sigla }}')" aria-pressed="{{ $abbreviation === $sigla ? 'true' : 'false' }}" @class([
                                                    'rounded-md border px-2.5 py-1 text-xs font-bold',
                                                    'border-accent bg-accent text-white' => $abbreviation === $sigla,
                                                    'border-line bg-card text-ink-2 hover:border-accent' => $abbreviation !== $sigla,
                                                ])>{{ $sigla }}</button>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif

                                @if (! $ready && $missing !== [])
                                    <p class="text-xs text-mute">Falta: {{ implode(', ', $missing) }}.</p>
                                @endif

                                <div class="flex gap-2">
                                    <button type="button" wire:click="applyMarking" class="btn-primary flex-1 text-sm" @disabled(! $ready || ! auth()->user()?->can('update', $chart))>Guardar hallazgo</button>
                                    <button type="button" wire:click="resetMarking" class="btn-outline text-sm">Cancelar</button>
                                </div>

                                @error('marking')
                                    <p class="text-xs text-danger" role="alert">{{ $message }}</p>
                                @enderror
                            </div>
                        @endif
                    @endif

                    @unless ($readOnly)
                        <details class="rounded-lg border border-line p-3" @if ($tooth !== null || $surfaces !== [] || $findingCode !== null) open @endif>
                            <summary class="cursor-pointer text-sm font-semibold text-ink">Catálogo de hallazgos MINSA</summary>

                            <div class="mt-3 flex flex-col gap-2">
                                <div class="flex flex-wrap gap-1.5" role="group" aria-label="Filtrar catálogo">
                                    @foreach (['tooth' => 'Pieza', 'surface' => 'Caras', 'multi' => 'Varias piezas', 'all' => 'Todos'] as $key => $label)
                                        <button
                                            type="button"
                                            wire:click="setGroup('{{ $key }}')"
                                            aria-pressed="{{ $group === $key ? 'true' : 'false' }}"
                                            @class([
                                                'h-8 rounded-full px-3 text-xs font-semibold',
                                                'bg-primary text-white' => $group === $key,
                                                'border border-line text-ink-2 hover:bg-accent-50' => $group !== $key,
                                            ])
                                        >{{ $label }}</button>
                                    @endforeach
                                </div>

                                <input type="search" wire:model.live.debounce.300ms="catalogSearch" class="input w-full text-sm" placeholder="Buscar hallazgo…" aria-label="Buscar hallazgo en el catálogo MINSA" />

                                <ul class="max-h-64 space-y-1 overflow-y-auto pr-1" aria-label="Hallazgos del catálogo">
                                    @forelse ($catalog as $item)
                                        <li>
                                            <button type="button" wire:click="pickFinding('{{ $item->code }}')" aria-pressed="{{ $findingCode === $item->code ? 'true' : 'false' }}" @class([
                                                'w-full rounded-lg px-2.5 py-2 text-left hover:bg-accent-50',
                                                'bg-accent-50 ring-1 ring-accent' => $findingCode === $item->code,
                                            ])>
                                                <span class="block text-sm font-medium text-ink">{{ $item->name }}</span>
                                                <span class="block text-[11px] text-mute">
                                                    {{ $item->numeral ? 'NTS 188 · '.$item->numeral : 'Convención de la clínica' }}
                                                    @if ($item->abbreviations)
                                                        · {{ implode(' / ', $item->abbreviations) }}
                                                    @endif
                                                </span>
                                            </button>
                                        </li>
                                    @empty
                                        <li class="py-2 text-sm text-mute">Sin resultados. Prueba otro grupo o borra la búsqueda.</li>
                                    @endforelse
                                </ul>
                            </div>
                        </details>
                    @endunless
                </aside>
            </div>
        @endif
    </div>

    @if ($voidFindingId !== null)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-ink/40 p-4" role="dialog" aria-modal="true" aria-labelledby="odo-void-title">
            <div class="card w-full max-w-md p-5">
                <h3 id="odo-void-title" class="font-semibold text-ink">Anular hallazgo</h3>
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

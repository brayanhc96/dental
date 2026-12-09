<?php

use App\Enums\PerioFurcation;
use App\Enums\PerioPrognosis;
use App\Models\Patient;
use App\Models\PeriodontogramSnapshot;
use App\Services\PeriodontogramService;
use App\Support\ClinicClock;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

/*
 * Periodontograma SEPA (réplica funcional de DentalPin `periodontogram`). Módulo aparte del odontograma MINSA:
 * no lo modifica, solo lo lee al abrir un borrador para marcar piezas ausentes e implantes.
 * Edición tipo hoja de cálculo: los números se guardan al salir de la celda; sangrado y placa se alternan con
 * un clic; movilidad, pronóstico y furcas rotan su valor en cada clic. Los datos clínicos no viajan en
 * propiedades públicas: se leen en with().
 */
new #[Layout('layouts.app')] class extends Component
{
    public Patient $patient;

    /** Sesión que se está viendo (null = borrador activo o, si no hay, la última cerrada). */
    public ?int $viewingId = null;

    /** Sesión base para comparar con la que se está viendo. */
    public ?int $compareId = null;

    public string $notes = '';

    public function mount(Patient $patient): void
    {
        $this->authorize('view', $patient);
        $this->patient = $patient;
    }

    private function service(): PeriodontogramService
    {
        return app(PeriodontogramService::class);
    }

    private function requireWrite(): void
    {
        abort_unless((bool) auth()->user()?->can(PeriodontogramService::WRITE), 403);
    }

    private function current(): ?PeriodontogramSnapshot
    {
        if ($this->viewingId !== null) {
            return $this->service()->find($this->patient, $this->viewingId);
        }

        $draft = $this->service()->activeDraft($this->patient);
        if ($draft !== null) {
            return $this->service()->find($this->patient, $draft->id);
        }

        $last = collect($this->service()->timeline($this->patient))->last();

        return $last !== null ? $this->service()->find($this->patient, $last['snapshot_id']) : null;
    }

    private function draft(): PeriodontogramSnapshot
    {
        $draft = $this->service()->activeDraft($this->patient);
        abort_if($draft === null, 404);

        return $draft;
    }

    public function openDraft(): void
    {
        $this->requireWrite();
        [, $created] = $this->service()->openDraft($this->patient, auth()->user());
        $this->viewingId = null;
        $this->notes = '';
        session()->flash('status', $created ? 'Nueva sesión periodontal abierta.' : 'Continúas el borrador en curso.');
    }

    public function saveSite(int $tooth, string $code, string $field, mixed $value): void
    {
        $this->requireWrite();
        abort_unless(in_array($field, ['probing_depth_mm', 'gingival_margin_mm'], true), 404);
        $raw = trim((string) $value);
        $parsed = $raw === '' ? null : (is_numeric($raw) ? (int) round((float) $raw) : $raw);
        $this->service()->updateSite($this->draft(), $tooth, $code, [$field => $parsed]);
    }

    public function toggleSite(int $tooth, string $code, string $field): void
    {
        $this->requireWrite();
        abort_unless(in_array($field, ['bleeding_on_probing', 'plaque'], true), 404);
        $draft = $this->draft();
        $current = (bool) $draft->sites()->where('tooth_number', $tooth)->where('site_code', $code)->value($field);
        $this->service()->updateSite($draft, $tooth, $code, [$field => ! $current]);
    }

    public function toggleTooth(int $tooth, string $field): void
    {
        $this->requireWrite();
        abort_unless(in_array($field, ['is_implant', 'is_present'], true), 404);
        $draft = $this->draft();
        $current = (bool) $draft->teeth()->where('tooth_number', $tooth)->value($field);
        $this->service()->updateTooth($draft, $tooth, [$field => ! $current]);
    }

    /** Movilidad, pronóstico y furcas: vacío → primer valor → … → vuelve a vacío. */
    public function cycleTooth(int $tooth, string $field): void
    {
        $this->requireWrite();
        $cycles = [
            'mobility' => [null, 0, 1, 2, 3],
            'prognosis' => [null, ...array_map(fn ($c) => $c->value, PerioPrognosis::cases())],
            'furcation_buccal' => [null, ...array_map(fn ($c) => $c->value, PerioFurcation::cases())],
            'furcation_lingual' => [null, ...array_map(fn ($c) => $c->value, PerioFurcation::cases())],
        ];
        abort_unless(array_key_exists($field, $cycles), 404);

        $draft = $this->draft();
        $row = $draft->teeth()->where('tooth_number', $tooth)->firstOrFail();
        if (! $row->is_present) {
            return;
        }
        $value = $row->getAttribute($field);
        $value = $value instanceof \BackedEnum ? $value->value : $value;
        $cycle = $cycles[$field];
        $index = array_search($value, $cycle, true);
        $next = $cycle[$index === false ? 0 : ($index + 1) % count($cycle)];

        $this->service()->updateTooth($draft, $tooth, [$field => $next]);
    }

    public function saveGingiva(int $tooth, mixed $value): void
    {
        $this->requireWrite();
        $raw = trim((string) $value);
        $parsed = $raw === '' ? null : (is_numeric($raw) ? (int) round((float) $raw) : $raw);
        $this->service()->updateTooth($this->draft(), $tooth, ['keratinized_gingiva_mm' => $parsed]);
    }

    public function closeSession(): void
    {
        $this->requireWrite();
        $this->service()->close($this->draft(), auth()->user(), $this->notes);
        $this->notes = '';
        $this->viewingId = null;
        session()->flash('status', 'Sesión cerrada. Queda en el historial y ya no se puede modificar.');
    }

    public function discardDraft(): void
    {
        $this->requireWrite();
        $this->service()->discard($this->draft());
        $this->notes = '';
        $this->viewingId = null;
        $this->compareId = null;
        session()->flash('status', 'Borrador descartado.');
    }

    public function viewSnapshot(int $id): void
    {
        $this->viewingId = $this->service()->find($this->patient, $id)->id;
        if ($this->compareId === $this->viewingId) {
            $this->compareId = null;
        }
    }

    public function backToCurrent(): void
    {
        $this->viewingId = null;
    }

    public function updatedCompareId(mixed $value): void
    {
        $this->compareId = $value === '' || $value === null ? null : (int) $value;
    }

    public function with(): array
    {
        $current = $this->current();
        $draft = $this->service()->activeDraft($this->patient);
        $timeline = $this->service()->timeline($this->patient);
        $teeth = $current?->teeth->keyBy('tooth_number') ?? collect();

        $compare = null;
        if ($current !== null && $this->compareId !== null && $this->compareId !== $current->id) {
            $base = PeriodontogramSnapshot::query()->where('patient_id', $this->patient->id)->find($this->compareId);
            $compare = $base !== null ? ['base' => $base, ...$this->service()->compare($base, $current)] : null;
        }

        return [
            'canWrite' => (bool) auth()->user()?->can(PeriodontogramService::WRITE),
            'current' => $current,
            'draft' => $draft,
            'timeline' => $timeline,
            'teeth' => $teeth,
            'indices' => $current !== null ? $this->service()->indices($current) : null,
            'compare' => $compare,
            'isHistory' => $this->viewingId !== null && $current !== null && ! $current->isDraft(),
        ];
    }
}; ?>

@php
    $readonly = ! $canWrite || $current === null || ! $current->isDraft();
    $local = fn ($d) => $d ? ClinicClock::toLocal($d)->format('d/m/Y') : '';
    $dmy = fn (string $ymd) => \Carbon\CarbonImmutable::parse($ymd)->format('d/m/Y');
    // Escala de sondaje (como DentalPin: ≤3 / 4 / 5–6 / ≥7) con los tokens de estado de la app.
    $pdClass = fn (?int $pd) => match (true) {
        $pd === null => 'bg-card text-ink',
        $pd <= 3 => 'bg-ok-50 text-ok',
        $pd === 4 => 'bg-warn-50 text-ink',
        $pd <= 6 => 'bg-warn text-card font-bold',
        default => 'bg-danger-50 text-danger font-bold',
    };
    $site = fn ($tooth, string $code) => $tooth?->sites->firstWhere('site_code', $code);
    $sign = fn ($n, int $dec = 1) => ($n > 0 ? '+' : '').number_format((float) $n, $dec, ',', '');
@endphp

<div>
    <x-page-header title="Periodontograma" :subtitle="$patient->full_name.' · '.$patient->clinical_record_number" :back="route('patients.show', $patient)">
        @if ($canWrite)
            <x-slot:actions>
                <button type="button" class="btn-primary" wire:click="openDraft" data-testid="perio-abrir">
                    <i class="ph-duotone ph-plus" aria-hidden="true"></i> {{ $draft ? 'Continuar borrador' : 'Abrir nueva sesión' }}
                </button>
            </x-slot:actions>
        @endif
    </x-page-header>

    @if (session('status'))
        <p class="mb-4 rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif
    @if ($errors->any())
        <p class="mb-4 rounded-lg border border-danger bg-danger-50 px-4 py-3 text-sm text-danger" role="alert" data-testid="perio-error">{{ $errors->first() }}</p>
    @endif

    @if ($current === null)
        <div class="card">
            <x-empty-state icon="ph-chart-bar-horizontal" title="Sin exploraciones periodontales todavía">
                Inicia una nueva sesión para registrar sondaje, margen gingival, sangrado, placa, movilidad, furcas y demás métricas SEPA.
                @if ($canWrite)
                    <x-slot:actions>
                        <button type="button" class="btn-primary" wire:click="openDraft">Iniciar exploración</button>
                    </x-slot:actions>
                @endif
            </x-empty-state>
        </div>
    @else
        {{-- Historial: una sesión cerrada por día + borrador. --}}
        @if ($timeline !== [] || $draft)
            <nav class="mb-4 flex flex-wrap items-center gap-2" aria-label="Historial de sesiones">
                <span class="text-xs font-semibold uppercase tracking-wide text-mute">Historial</span>
                @foreach ($timeline as $entry)
                    <button type="button" wire:key="tl-{{ $entry['snapshot_id'] }}" wire:click="viewSnapshot({{ $entry['snapshot_id'] }})"
                            @class(['rounded-full border px-3 py-1 text-xs', 'border-accent bg-accent-50 text-ink font-semibold' => $current->id === $entry['snapshot_id'], 'border-line text-ink-2 hover:border-accent' => $current->id !== $entry['snapshot_id']])
                            title="{{ $entry['change_count'] }} sitios sondados" aria-pressed="{{ $current->id === $entry['snapshot_id'] ? 'true' : 'false' }}">
                        {{ $dmy($entry['date']) }}
                    </button>
                @endforeach
                @if ($draft)
                    <button type="button" wire:click="backToCurrent"
                            @class(['rounded-full border px-3 py-1 text-xs', 'border-warn bg-warn-50 text-ink font-semibold' => $current->id === $draft->id, 'border-line text-ink-2 hover:border-warn' => $current->id !== $draft->id])>
                        Borrador en curso
                    </button>
                @endif
            </nav>
        @endif

        @if ($isHistory)
            <div class="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-info bg-info-50 px-4 py-3 text-sm text-ink" role="note" data-testid="perio-historial">
                <span><i class="ph-duotone ph-clock-counter-clockwise text-info" aria-hidden="true"></i> Viendo sesión del {{ $local($current->closed_at) }} (solo lectura).</span>
                <button type="button" class="btn-ghost text-sm" wire:click="backToCurrent">Volver al actual</button>
            </div>
        @endif

        {{-- Índices SEPA + acciones de la sesión. --}}
        <section class="card mb-4 p-4" aria-label="Índices periodontales" data-testid="perio-indices">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-2 text-sm text-ink-2">
                    <x-badge-status :status="$current->status" />
                    <span>Registrada el {{ $local($current->recorded_at) }}@if ($current->recorder) · {{ $current->recorder->name }}@endif</span>
                    @if (! $current->isDraft())<span>· cerrada el {{ $local($current->closed_at) }}</span>@endif
                </div>
                @if ($canWrite && $current->isDraft())
                    <div class="flex flex-wrap gap-2">
                        <x-confirm-dialog title="Descartar borrador" action="discardDraft" confirm="Descartar" danger>
                            <x-slot:trigger><button type="button" class="btn-outline" data-testid="perio-descartar">Descartar borrador</button></x-slot:trigger>
                            Se eliminarán todos los datos introducidos en esta sesión. Esta acción no se puede deshacer.
                        </x-confirm-dialog>
                        <x-confirm-dialog title="Cerrar sesión periodontal" action="closeSession" confirm="Cerrar sesión">
                            <x-slot:trigger><button type="button" class="btn-primary" data-testid="perio-cerrar">Cerrar sesión</button></x-slot:trigger>
                            Una vez cerrada, la sesión queda inmutable y aparece en el historial. Para correcciones tendrás que abrir una nueva sesión.
                        </x-confirm-dialog>
                    </div>
                @endif
            </div>

            <dl class="grid grid-cols-2 gap-3 md:grid-cols-4">
                @foreach ([['Sangrado (BoP)', number_format($indices['bop_pct'], 1, ',', '').' %'], ['Placa', number_format($indices['pi_pct'], 1, ',', '').' %'], ['CAL medio', number_format($indices['cal_mean_mm'], 1, ',', '').' mm'], ['Bolsas ≥ 5 mm', $indices['deep_pockets_count']]] as [$label, $value])
                    <div class="rounded-lg border border-line px-3 py-2">
                        <dt class="text-xs text-mute">{{ $label }}</dt>
                        <dd class="text-xl font-extrabold text-ink">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
            <p class="mt-2 text-xs text-mute">Porcentajes sobre 6 sitios por pieza presente{{ $current->isDraft() ? '; se recalculan en vivo y se congelan al cerrar' : '' }}.</p>

            @if ($canWrite && $current->isDraft())
                <div class="mt-3">
                    <label for="perio-notes" class="field-label">Nota (opcional)</label>
                    <textarea id="perio-notes" rows="2" class="field" wire:model="notes" maxlength="5000" placeholder="Observaciones de la exploración…"></textarea>
                </div>
            @elseif ($current->notes)
                <p class="mt-3 whitespace-pre-line text-sm text-ink"><span class="font-semibold">Nota:</span> {{ $current->notes }}</p>
            @endif
        </section>

        {{-- Comparación entre fechas. --}}
        @php $options = collect($timeline)->where('snapshot_id', '!=', $current->id); @endphp
        @if ($options->isNotEmpty())
            <section class="card mb-4 p-4" aria-label="Comparar sesiones" data-testid="perio-comparar">
                <div class="flex flex-wrap items-end gap-3">
                    <div class="w-full max-w-xs">
                        <label for="perio-compare" class="field-label">Comparar con la sesión del</label>
                        <select id="perio-compare" class="field" wire:model.live="compareId">
                            <option value="">Elegir fecha…</option>
                            @foreach ($options as $entry)
                                <option value="{{ $entry['snapshot_id'] }}">{{ $dmy($entry['date']) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <p class="pb-2 text-xs text-mute">Diferencia = sesión que estás viendo − sesión elegida.</p>
                </div>

                @if ($compare)
                    <div class="mt-4 overflow-x-auto">
                        <table class="w-full min-w-[420px] text-sm">
                            <thead>
                                <tr class="border-b border-line text-left text-xs text-mute">
                                    <th class="py-2 pr-3 font-medium">Índice</th>
                                    <th class="py-2 pr-3 font-medium">{{ $local($compare['base']->closed_at) }}</th>
                                    <th class="py-2 pr-3 font-medium">{{ $current->isDraft() ? 'Borrador' : $local($current->closed_at) }}</th>
                                    <th class="py-2 font-medium">Diferencia</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach (['bop_pct' => ['Sangrado (BoP)', ' %'], 'pi_pct' => ['Placa', ' %'], 'cal_mean_mm' => ['CAL medio', ' mm'], 'deep_pockets_count' => ['Bolsas ≥ 5 mm', '']] as $key => [$label, $unit])
                                    @php $d = $compare['delta'][$key]; $dec = $key === 'deep_pockets_count' ? 0 : 1; @endphp
                                    <tr class="border-b border-line last:border-0">
                                        <th scope="row" class="py-2 pr-3 text-left font-medium text-ink">{{ $label }}</th>
                                        <td class="py-2 pr-3 text-ink-2">{{ number_format((float) $compare['a'][$key], $dec, ',', '') }}{{ $unit }}</td>
                                        <td class="py-2 pr-3 text-ink-2">{{ number_format((float) $compare['b'][$key], $dec, ',', '') }}{{ $unit }}</td>
                                        <td @class(['py-2 font-semibold', 'text-danger' => $d > 0, 'text-ok' => $d < 0, 'text-ink-2' => $d == 0])>{{ $sign($d, $dec) }}{{ $unit }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="mt-3 text-xs text-mute">Sitios con sondaje distinto: {{ count($compare['sites']) }}.</p>
                    @if ($compare['sites'] !== [])
                        <ul class="mt-2 flex flex-wrap gap-2" data-testid="perio-sitios-cambiados">
                            @foreach (array_slice($compare['sites'], 0, 60) as $row)
                                <li @class(['rounded-full border px-2.5 py-0.5 text-xs', 'border-danger text-danger' => ($row['diff'] ?? 0) > 0, 'border-ok text-ok' => ($row['diff'] ?? 0) < 0, 'border-line text-ink-2' => ($row['diff'] ?? 0) === 0])>
                                    {{ $row['tooth'] }} {{ $row['site'] }}: {{ $row['before'] ?? '—' }} → {{ $row['after'] ?? '—' }} mm
                                </li>
                            @endforeach
                        </ul>
                    @endif
                @endif
            </section>
        @endif

        {{-- Gráfico SEPA: arcada superior e inferior. --}}
        @foreach (['upper' => ['Superior', 'Palatino'], 'lower' => ['Inferior', 'Lingual']] as $arch => [$heading, $inner])
            @php
                $order = PeriodontogramService::archOrder($arch);
                $toothRows = [
                    ['is_implant', 'Implante'], ['mobility', 'Movilidad'], ['prognosis', 'Pronóstico'],
                    ['furcation_buccal', 'Furca V'], ['furcation_lingual', 'Furca L/P'], ['keratinized_gingiva_mm', 'Anchura encía'],
                ];
                $siteRows = [['probing_depth_mm', 'Sondaje'], ['gingival_margin_mm', 'Margen'], ['cal', 'CAL'], ['plaque', 'Placa'], ['bleeding_on_probing', 'Sangrado']];
                $faces = [['Vestibular', PeriodontogramService::VESTIBULAR_SITES, $siteRows], [$inner, PeriodontogramService::PALATAL_SITES, array_reverse($siteRows)]];
                if ($arch === 'lower') {
                    $toothRows = array_reverse($toothRows);
                    $faces = [[$inner, PeriodontogramService::PALATAL_SITES, $siteRows], ['Vestibular', PeriodontogramService::VESTIBULAR_SITES, array_reverse($siteRows)]];
                }
            @endphp
            <section class="card mb-4 p-3" aria-label="Arcada {{ strtolower($heading) }}" data-testid="perio-arcada-{{ $arch }}">
                <header class="mb-2 flex flex-wrap items-center justify-between gap-2 px-1">
                    <h2 class="text-xs font-semibold uppercase tracking-wide text-mute">{{ $heading }}</h2>
                    <span class="text-[11px] text-mute">Vestibular (MV V DV) ↔ {{ $inner }} (ML L DL)</span>
                </header>
                <div class="overflow-x-auto">
                    <table class="w-max table-fixed border-collapse text-center text-xs">
                        <colgroup>
                            <col style="width: 104px">
                            @foreach ($order as $n)<col style="width: 22px"><col style="width: 22px"><col style="width: 22px">@endforeach
                        </colgroup>

                        @if ($arch === 'upper') <thead>@include('periodontogram.partials.numbers')</thead> @endif

                        <tbody>
                            @if ($arch === 'upper')
                                @include('periodontogram.partials.tooth-rows', ['rows' => $toothRows])
                            @endif

                            @foreach ($faces as [$faceLabel, $codes, $rows])
                                <tr><th colspan="{{ 1 + count($order) * 3 }}" class="bg-bg px-2 py-1 text-left text-[11px] font-semibold uppercase tracking-wide text-mute">{{ $faceLabel }}</th></tr>
                                @foreach ($rows as [$field, $label])
                                    <tr class="border-b border-line">
                                        <th scope="row" class="whitespace-nowrap px-2 py-0.5 text-left font-medium text-ink-2">{{ $label }}</th>
                                        @foreach ($order as $n)
                                            @php $tooth = $teeth[$n] ?? null; $present = $tooth?->is_present ?? true; @endphp
                                            @foreach ($codes as $code)
                                                @php $s = $site($tooth, $code); $cellRo = $readonly || ! $present; @endphp
                                                <td wire:key="{{ $arch }}-{{ $n }}-{{ $code }}-{{ $field }}-{{ $current->id }}" @class(['h-7 p-0', 'border-l border-line' => $loop->first, 'opacity-40' => ! $present])>
                                                    @if (in_array($field, ['probing_depth_mm', 'gingival_margin_mm'], true))
                                                        @php $v = $s?->{$field}; @endphp
                                                        @if ($cellRo)
                                                            <span @class(['flex h-7 items-center justify-center', $field === 'probing_depth_mm' ? $pdClass($v) : 'text-ink'])>{{ $v ?? '' }}</span>
                                                        @else
                                                            <input type="number" inputmode="numeric" value="{{ $v }}"
                                                                   min="{{ $field === 'probing_depth_mm' ? 0 : -5 }}" max="{{ $field === 'probing_depth_mm' ? 15 : 10 }}"
                                                                   aria-label="{{ $n }} {{ $code }} {{ $field === 'probing_depth_mm' ? 'sondaje (0–15 mm)' : 'margen gingival (−5 a 10 mm)' }}"
                                                                   title="{{ $code }} {{ $field === 'probing_depth_mm' ? 'sondaje (0–15 mm)' : 'margen gingival (−5 a 10 mm)' }}"
                                                                   x-on:focus="$el.select()"
                                                                   wire:change="saveSite({{ $n }}, '{{ $code }}', '{{ $field }}', $event.target.value)"
                                                                   @class(['h-7 w-full appearance-none border-0 p-0 text-center text-xs focus:outline-none focus:ring-2 focus:ring-inset focus:ring-accent [-moz-appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none', $field === 'probing_depth_mm' ? $pdClass($v) : 'bg-card text-ink'])>
                                                        @endif
                                                    @elseif ($field === 'cal')
                                                        <span class="flex h-7 items-center justify-center text-ink-2" title="CAL = sondaje + margen">{{ $s?->cal() ?? '' }}</span>
                                                    @else
                                                        @php $on = (bool) $s?->{$field}; $dot = $field === 'bleeding_on_probing' ? 'bg-danger' : 'bg-info'; @endphp
                                                        <button type="button" @disabled($cellRo)
                                                                @if (! $cellRo) wire:click="toggleSite({{ $n }}, '{{ $code }}', '{{ $field }}')" @endif
                                                                aria-pressed="{{ $on ? 'true' : 'false' }}"
                                                                aria-label="{{ $n }} {{ $code }} {{ $field === 'bleeding_on_probing' ? 'sangrado' : 'placa' }}"
                                                                title="{{ $code }} {{ $field === 'bleeding_on_probing' ? 'sangrado' : 'placa' }}{{ $cellRo ? '' : ' (clic para alternar)' }}"
                                                                class="flex h-7 w-full items-center justify-center enabled:hover:bg-accent-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-accent">
                                                            <span @class(['size-3 rounded-sm', $dot => $on, 'border border-line-field' => ! $on])></span>
                                                        </button>
                                                    @endif
                                                </td>
                                            @endforeach
                                        @endforeach
                                    </tr>
                                @endforeach
                            @endforeach

                            @if ($arch === 'lower')
                                @include('periodontogram.partials.tooth-rows', ['rows' => $toothRows])
                            @endif
                        </tbody>

                        @if ($arch === 'lower') <tfoot>@include('periodontogram.partials.numbers')</tfoot> @endif
                    </table>
                </div>
            </section>
        @endforeach

        <p class="text-xs text-mute">
            Sondaje: <span class="rounded bg-ok-50 px-1 text-ok">≤ 3</span> <span class="rounded bg-warn-50 px-1 text-ink">4</span>
            <span class="rounded bg-warn px-1 font-bold text-card">5–6</span> <span class="rounded bg-danger-50 px-1 font-bold text-danger">≥ 7</span> mm ·
            CAL = sondaje + margen (margen positivo = recesión) · Furca: 0, I, II, III · Pronóstico: B bueno, M medio, D dudoso, ✕ sin esperanza.
            @unless ($readonly) Clic en el número de la pieza para marcarla ausente o presente. @endunless
        </p>
    @endif
</div>

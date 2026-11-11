<?php

use App\Enums\PerioPrognosis;
use App\Models\Patient;
use App\Models\PeriodontogramSnapshot;
use App\Services\PeriodontogramService;
use App\Support\PeriodontalChart;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

/**
 * Pestaña «Periodontograma» de la ficha del paciente (Brief L, port DentalPin).
 * Grilla de 6 sitios por pieza con gráfico por arcada, captura por teclado, índices y comparación.
 * Lectura con periodontogram.view; captura/cierre/descarte con periodontogram.edit (lo valida el servicio).
 */
new class extends Component
{
    #[Locked]
    public int $patientId = 0;

    public ?int $snapshotId = null;

    /** Examen con el que se compara ('' = ninguno). Texto para que el <select> vacío no rompa el tipo. */
    public string $compareId = '';

    public string $notes = '';

    public function mount(int $patientId): void
    {
        $patient = Patient::query()->findOrFail($patientId);
        abort_unless(auth()->user()?->can('viewPeriodontogram', $patient), 403);

        $this->patientId = $patient->id;
        $this->snapshotId = app(PeriodontogramService::class)->draftFor($patient)?->id
            ?? $this->snapshotsQuery()->orderByDesc('recorded_on')->orderByDesc('id')->value('id');
        $this->syncNotes();
    }

    public function openDraft(): void
    {
        $this->run(function (): void {
            $snapshot = app(PeriodontogramService::class)->openDraft($this->patient());
            $this->snapshotId = $snapshot->id;
            $this->compareId = '';
            $this->syncNotes();
            session()->flash('status', 'Examen periodontal abierto en borrador.');
        });
    }

    public function selectSnapshot(int $id): void
    {
        $this->snapshotId = $this->snapshotsQuery()->whereKey($id)->value('id');

        if ((int) $this->compareId === $this->snapshotId) {
            $this->compareId = '';
        }

        $this->resetErrorBag();
        $this->syncNotes();
    }

    public function updatedCompareId(): void
    {
        if ($this->compareId !== '' && (int) $this->compareId === $this->snapshotId) {
            $this->compareId = '';
        }
    }

    public function saveSite(int $tooth, string $site, string $field, mixed $value = null): void
    {
        if (! in_array($field, ['probing_depth_mm', 'gingival_margin_mm'], true)) {
            $this->addError('form', 'Campo inválido.');

            return;
        }

        $this->run(fn () => app(PeriodontogramService::class)->updateSite($this->current(), $tooth, $site, [$field => $value]));
    }

    public function toggleSite(int $tooth, string $site, string $flag): void
    {
        $this->run(fn () => app(PeriodontogramService::class)->toggleSiteFlag($this->current(), $tooth, $site, $flag));
    }

    public function saveTooth(int $tooth, string $field, mixed $value = null): void
    {
        if (! in_array($field, ['mobility', 'furcation_buccal', 'furcation_lingual', 'prognosis', 'keratinized_gingiva_mm'], true)) {
            $this->addError('form', 'Campo inválido.');

            return;
        }

        $this->run(fn () => app(PeriodontogramService::class)->updateTooth($this->current(), $tooth, [$field => $value]));
    }

    /** Presente, ausente o implante (el implante cuenta como pieza presente). */
    public function saveToothState(int $tooth, string $state): void
    {
        $data = match ($state) {
            'present' => ['is_present' => true, 'is_implant' => false],
            'absent' => ['is_present' => false],
            'implant' => ['is_implant' => true],
            default => null,
        };

        if ($data === null) {
            $this->addError('form', 'Estado de pieza inválido.');

            return;
        }

        $this->run(fn () => app(PeriodontogramService::class)->updateTooth($this->current(), $tooth, $data));
    }

    public function saveNotes(): void
    {
        $this->run(function (): void {
            app(PeriodontogramService::class)->updateNotes($this->current(), $this->notes);
            session()->flash('status', 'Notas guardadas.');
        });
    }

    public function closeSnapshot(): void
    {
        $this->run(function (): void {
            app(PeriodontogramService::class)->close($this->current(), $this->notes);
            session()->flash('status', 'Examen cerrado. Los índices quedaron registrados.');
        });
    }

    public function discardDraft(): void
    {
        $this->run(function (): void {
            app(PeriodontogramService::class)->discard($this->current());
            $this->snapshotId = $this->snapshotsQuery()->orderByDesc('recorded_on')->orderByDesc('id')->value('id');
            $this->compareId = '';
            $this->syncNotes();
            session()->flash('status', 'Borrador descartado.');
        });
    }

    private function run(\Closure $action): void
    {
        $this->resetErrorBag();

        try {
            $action();
        } catch (ValidationException $exception) {
            $this->addError('form', (string) collect($exception->errors())->flatten()->first());
        }
    }

    private function patient(): Patient
    {
        return Patient::query()->findOrFail($this->patientId);
    }

    private function snapshotsQuery()
    {
        return PeriodontogramSnapshot::query()->where('patient_id', $this->patientId);
    }

    private function current(): PeriodontogramSnapshot
    {
        return $this->snapshotsQuery()->whereKey((int) $this->snapshotId)->firstOrFail();
    }

    private function syncNotes(): void
    {
        $this->notes = (string) ($this->snapshotId
            ? $this->snapshotsQuery()->whereKey($this->snapshotId)->value('notes')
            : '');
    }

    private static function isBefore(PeriodontogramSnapshot $a, PeriodontogramSnapshot $b): bool
    {
        $da = $a->recorded_on->toDateString();
        $db = $b->recorded_on->toDateString();

        return $da === $db ? $a->id < $b->id : $da < $db;
    }

    public function with(): array
    {
        $service = app(PeriodontogramService::class);
        $user = auth()->user();
        $patient = $this->patient();

        $history = $this->snapshotsQuery()
            ->with('recorder:id,name')
            ->orderByDesc('recorded_on')
            ->orderByDesc('id')
            ->get();

        $snapshot = $this->snapshotId ? $history->firstWhere('id', $this->snapshotId) : null;
        $grid = $snapshot ? $service->grid($snapshot) : [];

        $other = ($snapshot && $this->compareId !== '') ? $history->firstWhere('id', (int) $this->compareId) : null;
        $other = ($other && $other->id !== $snapshot->id) ? $other : null;
        $compareGrid = $other ? $service->grid($other) : null;

        $comparison = null;

        if ($other) {
            [$from, $to] = self::isBefore($other, $snapshot) ? [$other, $snapshot] : [$snapshot, $other];
            $comparison = ['from' => $from, 'to' => $to] + $service->compare($from, $to);
        }

        $arches = [
            [
                'key' => 'upper', 'label' => 'Arcada superior', 'teeth' => PeriodontogramService::UPPER_TEETH,
                'faces' => [['face' => 'buccal', 'label' => 'Vestibular', 'top' => true], ['face' => 'lingual', 'label' => 'Palatino', 'top' => false]],
            ],
            [
                'key' => 'lower', 'label' => 'Arcada inferior', 'teeth' => PeriodontogramService::LOWER_TEETH,
                'faces' => [['face' => 'lingual', 'label' => 'Lingual', 'top' => true], ['face' => 'buccal', 'label' => 'Vestibular', 'top' => false]],
            ],
        ];

        $charts = [];

        if ($snapshot) {
            foreach ($arches as $arch) {
                foreach ($arch['faces'] as $face) {
                    $charts[$arch['key']][$face['face']] = PeriodontalChart::build($arch['teeth'], $grid, $face['face'], $face['top'], $compareGrid);
                }
            }
        }

        $canEdit = $user?->can('periodontogram.edit') ?? false;

        return [
            'patient' => $patient,
            'history' => $history,
            'snapshot' => $snapshot,
            'grid' => $grid,
            'indices' => $snapshot ? $service->indices($snapshot) : null,
            'other' => $other,
            'comparison' => $comparison,
            'arches' => $arches,
            'charts' => $charts,
            'hasDraft' => $history->contains(fn (PeriodontogramSnapshot $s): bool => $s->isDraft()),
            'flags' => $service->odontogramFlags($patient),
            'canEdit' => $canEdit,
            'editable' => $snapshot !== null && $snapshot->isDraft() && $canEdit,
            'canPdf' => $snapshot !== null && ($user?->can('viewClinical', $patient) ?? false),
            'prognoses' => PerioPrognosis::cases(),
        ];
    }
}; ?>

@php
    $fmt = function ($value, int $decimals = 1): string {
        if ($value === null) {
            return '—';
        }
        $text = number_format((float) $value, $decimals, '.', '');

        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    };
    $furcationTeeth = [18, 17, 16, 14, 24, 26, 27, 28, 48, 47, 46, 36, 37, 38];
    $siteFlags = [
        'bleeding' => ['label' => 'Sangrado', 'on' => 'border-danger bg-danger'],
        'plaque' => ['label' => 'Placa', 'on' => 'border-info bg-info'],
        'suppuration' => ['label' => 'Supuración', 'on' => 'border-warn bg-warn'],
    ];
    $rowLabel = 'sticky left-0 z-10 bg-card px-2 py-1 text-left text-[11px] font-medium text-ink-2';
    $cellInput = 'h-6 w-full min-w-0 rounded-sm border-0 bg-transparent p-0 text-center font-num text-xs focus:bg-accent-50 focus:ring-1 focus:ring-accent';
    $cellSelect = 'h-6 w-full min-w-0 rounded-sm border-line-field bg-card py-0 pl-1 pr-5 text-[11px] text-ink focus:ring-accent';
    $indexLabels = [
        'bop_pct' => ['Sangrado al sondaje (BoP)', '%'],
        'pi_pct' => ['Índice de placa', '%'],
        'cal_mean_mm' => ['NIC medio', 'mm'],
        'sites_4mm' => ['Sitios con PS ≥ 4 mm', ''],
        'deep_teeth_5mm' => ['Piezas con PS ≥ 5 mm', ''],
    ];
@endphp

<div class="space-y-4">
    @if (session('status'))
        <p class="rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif

    @error('form')
        <p class="rounded-lg border border-danger bg-danger-50 px-4 py-3 text-sm text-danger" role="alert">{{ $message }}</p>
    @enderror

    <div class="card flex flex-wrap items-center justify-between gap-3 p-5">
        <div>
            <h2 class="text-sm font-semibold uppercase tracking-wide text-mute">Periodontograma</h2>
            @if ($snapshot)
                <p class="mt-1 text-sm text-ink">
                    Examen del <span class="font-num">{{ $snapshot->recorded_on->format('d/m/Y') }}</span>
                    · <span class="{{ $snapshot->isDraft() ? 'text-warn' : 'text-ok' }} font-medium">{{ $snapshot->status->label() }}</span>
                    @if ($snapshot->recorder)
                        · {{ $snapshot->recorder->name }}
                    @endif
                </p>
            @endif
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if ($canEdit && ! $hasDraft)
                <button type="button" class="btn-primary" wire:click="openDraft">Nuevo examen</button>
            @endif
            @if ($canEdit && $hasDraft && ! $snapshot?->isDraft())
                <button type="button" class="btn-outline" wire:click="openDraft">Ir al borrador</button>
            @endif
            @if ($editable)
                <button type="button" class="btn-primary" wire:click="closeSnapshot"
                    wire:confirm="¿Cerrar el examen? Ya no se podrá modificar.">Cerrar examen</button>
                <button type="button" class="btn-danger" wire:click="discardDraft"
                    wire:confirm="¿Descartar el borrador? Se pierden los datos registrados.">Descartar borrador</button>
            @endif
            @if ($canPdf)
                <a class="btn-outline" href="{{ route('patients.periodontogram.pdf', [$patient, $snapshot]) }}">Descargar PDF</a>
            @endif
        </div>
    </div>

    @if (! $snapshot)
        <div class="card p-5">
            <x-empty-state icon="ph-tooth" title="Sin exámenes periodontales">
                @if ($canEdit)
                    Registra el primer examen con «Nuevo examen». Las piezas ausentes e implantes se toman del odontograma.
                @else
                    Aún no hay exámenes periodontales registrados para este paciente.
                @endif
            </x-empty-state>
        </div>
    @else
        @if ($flags['missing'] !== [] || $flags['implants'] !== [])
            <p class="rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink-2">
                Según el odontograma:
                @if ($flags['missing'] !== [])
                    ausentes <span class="font-num">{{ implode(', ', $flags['missing']) }}</span>@if ($flags['implants'] !== []);@endif
                @endif
                @if ($flags['implants'] !== [])
                    implantes <span class="font-num">{{ implode(', ', $flags['implants']) }}</span>
                @endif
                . El odontograma no se modifica desde aquí.
            </p>
        @endif

        {{-- Índices --}}
        @php
            $bop = $indices['bop_pct'] ?? null;
            $bopTone = $bop === null ? 'text-ink' : ($bop < 10 ? 'text-ok' : ($bop <= 30 ? 'text-warn' : 'text-danger'));
        @endphp
        <div class="grid grid-cols-2 gap-3 md:grid-cols-3 nav:grid-cols-6">
            <div class="card p-4">
                <p class="text-xs text-mute">Sangrado (BoP)</p>
                <p class="font-num text-2xl font-semibold {{ $bopTone }}">{{ $fmt($bop) }}@if ($bop !== null)<span class="text-sm">%</span>@endif</p>
            </div>
            <div class="card p-4">
                <p class="text-xs text-mute">Índice de placa</p>
                <p class="font-num text-2xl font-semibold text-ink">{{ $fmt($indices['pi_pct'] ?? null) }}@if (($indices['pi_pct'] ?? null) !== null)<span class="text-sm">%</span>@endif</p>
            </div>
            <div class="card p-4">
                <p class="text-xs text-mute">Sitios PS ≥ 4 mm</p>
                <p class="font-num text-2xl font-semibold {{ ($indices['sites_4mm'] ?? 0) > 0 ? 'text-danger' : 'text-ink' }}">{{ $indices['sites_4mm'] ?? 0 }}</p>
            </div>
            <div class="card p-4">
                <p class="text-xs text-mute">Piezas PS ≥ 5 mm</p>
                <p class="font-num text-2xl font-semibold text-ink">{{ $indices['deep_teeth_5mm'] ?? 0 }}</p>
            </div>
            <div class="card p-4">
                <p class="text-xs text-mute">NIC medio</p>
                <p class="font-num text-2xl font-semibold text-ink">{{ $fmt($indices['cal_mean_mm'] ?? null, 2) }}@if (($indices['cal_mean_mm'] ?? null) !== null)<span class="text-sm"> mm</span>@endif</p>
            </div>
            <div class="card p-4">
                <p class="text-xs text-mute">Piezas presentes</p>
                <p class="font-num text-2xl font-semibold text-ink">{{ $indices['present_teeth'] ?? 0 }}</p>
                <p class="text-xs text-mute">{{ $indices['measured_sites'] ?? 0 }} sitios medidos</p>
            </div>
        </div>

        @if ($editable)
            <p class="text-xs text-mute">
                Teclado: escribe la profundidad de sondaje (PS) y pasa sola a la siguiente casilla; <kbd>Enter</kbd> o <kbd>→</kbd> avanzan,
                <kbd>←</kbd> retrocede, <kbd>↑</kbd> <kbd>↓</kbd> cambian de fila. En una casilla: <kbd>B</kbd> sangrado, <kbd>P</kbd> placa,
                <kbd>S</kbd> supuración. MG negativo = recesión… positivo = agrandamiento (NIC = PS + MG).
            </p>
        @endif

        {{-- Grilla por arcada --}}
        <div
            x-data="{
                maxRow: 7,
                go(r, c) {
                    const el = document.getElementById('perio-' + r + '-' + c);
                    if (! el) { return false; }
                    el.focus();
                    el.select();
                    return true;
                },
                step(el, dr, dc) {
                    let r = Number(el.dataset.r);
                    let c = Number(el.dataset.c);
                    for (let i = 0; i < 400; i++) {
                        r += dr;
                        c += dc;
                        if (c > 47) { c = 0; r += 1; }
                        if (c < 0) { c = 47; r -= 1; }
                        if (r < 0 || r > this.maxRow) { return; }
                        if (this.go(r, c)) { return; }
                    }
                },
                autoNext(el) {
                    if (/^([02-9]|1[0-5])$/.test(el.value)) { this.step(el, 0, 1); }
                },
                onKey(e) {
                    const el = e.target;
                    if (! el.dataset || el.dataset.r === undefined) { return; }
                    const k = e.key;
                    const flags = { b: 'bleeding', p: 'plaque', s: 'suppuration' };
                    if (k === 'ArrowRight' || k === 'Enter') { e.preventDefault(); this.step(el, 0, 1); }
                    else if (k === 'ArrowLeft') { e.preventDefault(); this.step(el, 0, -1); }
                    else if (k === 'ArrowDown') { e.preventDefault(); this.step(el, 1, 0); }
                    else if (k === 'ArrowUp') { e.preventDefault(); this.step(el, -1, 0); }
                    else if (flags[k.toLowerCase()] && ! e.ctrlKey && ! e.metaKey) {
                        e.preventDefault();
                        this.$wire.toggleSite(Number(el.dataset.tooth), el.dataset.site, flags[k.toLowerCase()]);
                    }
                },
            }"
            x-on:keydown="onKey($event)"
            class="space-y-4"
        >
            @php $r = 0; @endphp
            @foreach ($arches as $arch)
                @php $teeth = $arch['teeth']; @endphp
                <section class="card p-3" aria-label="{{ $arch['label'] }}">
                    <h3 class="mb-2 px-2 text-sm font-semibold uppercase tracking-wide text-mute">{{ $arch['label'] }}</h3>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[1340px] table-fixed border-collapse text-center text-xs">
                            <colgroup>
                                <col class="w-28">
                                @for ($i = 0; $i < 48; $i++)
                                    <col>
                                @endfor
                            </colgroup>
                            <tbody>
                                {{-- Datos por pieza --}}
                                <tr class="border-b border-line">
                                    <th scope="row" class="{{ $rowLabel }}">Estado</th>
                                    @foreach ($teeth as $t)
                                        @php $tooth = $grid[$t]['tooth']; $state = ! $tooth['is_present'] ? 'absent' : ($tooth['is_implant'] ? 'implant' : 'present'); @endphp
                                        <td colspan="3" class="border-x border-line px-0.5 py-0.5">
                                            @if ($editable)
                                                <select class="{{ $cellSelect }}" aria-label="Estado pieza {{ $t }}"
                                                    x-on:change="$wire.saveToothState({{ $t }}, $event.target.value)">
                                                    <option value="present" @selected($state === 'present')>Presente</option>
                                                    <option value="absent" @selected($state === 'absent')>Ausente</option>
                                                    <option value="implant" @selected($state === 'implant')>Implante</option>
                                                </select>
                                            @else
                                                <span class="text-[11px] {{ $state === 'absent' ? 'text-mute' : 'text-ink' }}">{{ ['present' => 'Presente', 'absent' => 'Ausente', 'implant' => 'Implante'][$state] }}</span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                                <tr class="border-b border-line">
                                    <th scope="row" class="{{ $rowLabel }}">Movilidad</th>
                                    @foreach ($teeth as $t)
                                        @php $tooth = $grid[$t]['tooth']; @endphp
                                        <td colspan="3" class="border-x border-line px-0.5 py-0.5 {{ $tooth['is_present'] ? '' : 'bg-bg' }}">
                                            @if (! $tooth['is_present'])
                                                <span class="text-mute">—</span>
                                            @elseif ($editable)
                                                <select class="{{ $cellSelect }}" aria-label="Movilidad pieza {{ $t }}"
                                                    x-on:change="$wire.saveTooth({{ $t }}, 'mobility', $event.target.value)">
                                                    <option value="" @selected($tooth['mobility'] === null)>–</option>
                                                    @foreach ([0, 1, 2, 3] as $m)
                                                        <option value="{{ $m }}" @selected($tooth['mobility'] === $m)>{{ $m }}</option>
                                                    @endforeach
                                                </select>
                                            @else
                                                <span class="font-num">{{ $tooth['mobility'] ?? '' }}</span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                                <tr class="border-b border-line">
                                    <th scope="row" class="{{ $rowLabel }}">Pronóstico</th>
                                    @foreach ($teeth as $t)
                                        @php $tooth = $grid[$t]['tooth']; @endphp
                                        <td colspan="3" class="border-x border-line px-0.5 py-0.5 {{ $tooth['is_present'] ? '' : 'bg-bg' }}">
                                            @if (! $tooth['is_present'])
                                                <span class="text-mute">—</span>
                                            @elseif ($editable)
                                                <select class="{{ $cellSelect }}" aria-label="Pronóstico pieza {{ $t }}"
                                                    x-on:change="$wire.saveTooth({{ $t }}, 'prognosis', $event.target.value)">
                                                    <option value="" @selected($tooth['prognosis'] === null)>–</option>
                                                    @foreach ($prognoses as $p)
                                                        <option value="{{ $p->value }}" @selected($tooth['prognosis'] === $p->value)>{{ $p->label() }}</option>
                                                    @endforeach
                                                </select>
                                            @else
                                                <span class="text-[11px]">{{ $tooth['prognosis'] ? \App\Enums\PerioPrognosis::from($tooth['prognosis'])->label() : '' }}</span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                                <tr class="border-b-2 border-line">
                                    <th scope="row" class="{{ $rowLabel }}" title="Encía queratinizada (mm)">Encía querat.</th>
                                    @foreach ($teeth as $t)
                                        @php $tooth = $grid[$t]['tooth']; @endphp
                                        <td colspan="3" class="border-x border-line px-0.5 py-0.5 {{ $tooth['is_present'] ? '' : 'bg-bg' }}">
                                            @if (! $tooth['is_present'])
                                                <span class="text-mute">—</span>
                                            @elseif ($editable)
                                                <input type="text" inputmode="numeric" maxlength="2" autocomplete="off"
                                                    class="{{ $cellInput }} text-ink" aria-label="Encía queratinizada pieza {{ $t }}"
                                                    value="{{ $tooth['keratinized_gingiva_mm'] }}"
                                                    x-on:change="$wire.saveTooth({{ $t }}, 'keratinized_gingiva_mm', $event.target.value)">
                                            @else
                                                <span class="font-num">{{ $tooth['keratinized_gingiva_mm'] ?? '' }}</span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>

                                @foreach ($arch['faces'] as $faceInfo)
                                    @php
                                        $face = $faceInfo['face'];
                                        $chart = $charts[$arch['key']][$face];
                                        $furcField = $face === 'buccal' ? 'furcation_buccal' : 'furcation_lingual';
                                        $rows = ['furcation', 'bleeding', 'plaque', 'suppuration', 'pd', 'gm', 'cal', 'chart'];
                                        if (! $faceInfo['top']) {
                                            $rows = array_reverse($rows);
                                        }
                                    @endphp

                                    @if (! $faceInfo['top'])
                                        {{-- Fila de números de pieza entre las dos caras --}}
                                        <tr class="border-y-2 border-line bg-bg">
                                            <th scope="row" class="sticky left-0 z-10 bg-bg px-2 py-1 text-left text-[11px] font-semibold text-ink">Pieza</th>
                                            @foreach ($teeth as $t)
                                                @php $tooth = $grid[$t]['tooth']; @endphp
                                                <td colspan="3" class="border-x border-line py-1 font-num text-sm font-semibold {{ $tooth['is_present'] ? 'text-ink' : 'text-mute line-through' }}">
                                                    {{ $t }}@if ($tooth['is_implant'])<span class="ml-0.5 text-[10px] font-medium text-info" title="Implante">IMP</span>@endif
                                                </td>
                                            @endforeach
                                        </tr>
                                    @endif

                                    @foreach ($rows as $row)
                                        @if ($row === 'chart')
                                            <tr>
                                                <th scope="row" class="{{ $rowLabel }}">{{ $faceInfo['label'] }}</th>
                                                <td colspan="48" class="p-0">
                                                    <svg viewBox="0 0 {{ $chart['width'] }} {{ $chart['height'] }}" preserveAspectRatio="none"
                                                        class="block h-20 w-full" role="img"
                                                        aria-label="Gráfico {{ mb_strtolower($faceInfo['label']) }}, {{ mb_strtolower($arch['label']) }}">
                                                        @foreach ($chart['absent'] as $x)
                                                            <rect x="{{ $x }}" y="0" width="30" height="{{ $chart['height'] }}" class="fill-bg" />
                                                        @endforeach
                                                        @for ($i = 1; $i < count($teeth); $i++)
                                                            <line x1="{{ $i * 30 }}" x2="{{ $i * 30 }}" y1="0" y2="{{ $chart['height'] }}" class="stroke-line" vector-effect="non-scaling-stroke" />
                                                        @endfor
                                                        @foreach ($chart['gridlines'] as $gy)
                                                            <line x1="0" x2="{{ $chart['width'] }}" y1="{{ $gy }}" y2="{{ $gy }}" class="stroke-line" stroke-dasharray="2 3" vector-effect="non-scaling-stroke" />
                                                        @endforeach
                                                        <line x1="0" x2="{{ $chart['width'] }}" y1="{{ $chart['baseline'] }}" y2="{{ $chart['baseline'] }}" class="stroke-mute" vector-effect="non-scaling-stroke" />
                                                        @foreach ($chart['compare'] as $points)
                                                            <polyline points="{{ $points }}" fill="none" class="stroke-mute" stroke-width="1.5" stroke-dasharray="4 3" vector-effect="non-scaling-stroke" />
                                                        @endforeach
                                                        @foreach ($chart['margin'] as $points)
                                                            <polyline points="{{ $points }}" fill="none" class="stroke-info" stroke-width="1.5" vector-effect="non-scaling-stroke" />
                                                        @endforeach
                                                        @foreach ($chart['pocket'] as $points)
                                                            <polyline points="{{ $points }}" fill="none" class="stroke-danger" stroke-width="2" vector-effect="non-scaling-stroke" />
                                                        @endforeach
                                                    </svg>
                                                </td>
                                            </tr>
                                        @elseif ($row === 'furcation')
                                            <tr class="border-b border-line">
                                                <th scope="row" class="{{ $rowLabel }}">Furca {{ $face === 'buccal' ? 'V' : ($arch['key'] === 'upper' ? 'P' : 'L') }}</th>
                                                @foreach ($teeth as $t)
                                                    @php $tooth = $grid[$t]['tooth']; $hasFurc = in_array($t, $furcationTeeth, true) && $tooth['is_present'] && ! $tooth['is_implant']; @endphp
                                                    <td colspan="3" class="border-x border-line px-0.5 py-0.5 {{ $tooth['is_present'] ? '' : 'bg-bg' }}">
                                                        @if (! $hasFurc)
                                                            <span class="text-mute">·</span>
                                                        @elseif ($editable)
                                                            <select class="{{ $cellSelect }}" aria-label="Furca pieza {{ $t }}"
                                                                x-on:change="$wire.saveTooth({{ $t }}, '{{ $furcField }}', $event.target.value)">
                                                                <option value="" @selected($tooth[$furcField] === null)>–</option>
                                                                @foreach (\App\Services\PeriodontogramService::FURCATIONS as $f)
                                                                    <option value="{{ $f }}" @selected($tooth[$furcField] === $f)>{{ $f }}</option>
                                                                @endforeach
                                                            </select>
                                                        @else
                                                            <span class="font-num">{{ $tooth[$furcField] ?? '' }}</span>
                                                        @endif
                                                    </td>
                                                @endforeach
                                            </tr>
                                        @elseif (isset($siteFlags[$row]))
                                            <tr class="border-b border-line">
                                                <th scope="row" class="{{ $rowLabel }}">{{ $siteFlags[$row]['label'] }}</th>
                                                @foreach ($teeth as $i => $t)
                                                    @php $present = $grid[$t]['tooth']['is_present']; @endphp
                                                    @foreach (\App\Services\PeriodontogramService::displaySites($t, $face) as $k => $code)
                                                        @php $on = $grid[$t]['sites'][$code][$row]; @endphp
                                                        <td class="{{ $k === 0 ? 'border-l border-line' : '' }} {{ $present ? '' : 'bg-bg' }} py-1">
                                                            @if (! $present)
                                                            @elseif ($editable)
                                                                <button type="button" tabindex="-1"
                                                                    wire:click="toggleSite({{ $t }}, '{{ $code }}', '{{ $row }}')"
                                                                    class="mx-auto block h-3.5 w-3.5 rounded-full border {{ $on ? $siteFlags[$row]['on'] : 'border-line-field bg-card' }}"
                                                                    aria-pressed="{{ $on ? 'true' : 'false' }}"
                                                                    aria-label="{{ $siteFlags[$row]['label'] }} pieza {{ $t }} {{ $code }}"></button>
                                                            @elseif ($on)
                                                                <span class="mx-auto block h-3.5 w-3.5 rounded-full border {{ $siteFlags[$row]['on'] }}"
                                                                    role="img" aria-label="{{ $siteFlags[$row]['label'] }} pieza {{ $t }} {{ $code }}"></span>
                                                            @endif
                                                        </td>
                                                    @endforeach
                                                @endforeach
                                            </tr>
                                        @else
                                            {{-- pd / gm / cal --}}
                                            @php
                                                $field = ['pd' => 'probing_depth_mm', 'gm' => 'gingival_margin_mm', 'cal' => 'cal'][$row];
                                                $label = ['pd' => 'PS (mm)', 'gm' => 'MG (mm)', 'cal' => 'NIC (mm)'][$row];
                                                $isInput = $editable && $row !== 'cal';
                                            @endphp
                                            <tr class="border-b border-line {{ $row === 'cal' ? 'bg-bg/60' : '' }}">
                                                <th scope="row" class="{{ $rowLabel }}">{{ $label }}</th>
                                                @foreach ($teeth as $i => $t)
                                                    @php $present = $grid[$t]['tooth']['is_present']; @endphp
                                                    @foreach (\App\Services\PeriodontogramService::displaySites($t, $face) as $k => $code)
                                                        @php
                                                            $value = $grid[$t]['sites'][$code][$field];
                                                            $deep = $row === 'pd' && $value !== null && $value >= 4;
                                                            $tone = $deep ? 'font-semibold text-danger' : 'text-ink';
                                                            $c = $i * 3 + $k;
                                                        @endphp
                                                        <td class="{{ $k === 0 ? 'border-l border-line' : '' }} {{ ! $present ? 'bg-bg' : ($row === 'pd' && $value !== null && $value >= 6 ? 'bg-danger-50' : '') }} px-px py-0.5">
                                                            @if (! $present)
                                                            @elseif ($isInput)
                                                                <input id="perio-{{ $r }}-{{ $c }}" data-r="{{ $r }}" data-c="{{ $c }}"
                                                                    data-tooth="{{ $t }}" data-site="{{ $code }}"
                                                                    type="text" inputmode="{{ $row === 'pd' ? 'numeric' : 'text' }}" maxlength="{{ $row === 'pd' ? 2 : 3 }}" autocomplete="off"
                                                                    class="{{ $cellInput }} {{ $tone }}"
                                                                    aria-label="{{ $row === 'pd' ? 'Profundidad de sondaje' : 'Margen gingival' }} pieza {{ $t }} {{ $code }}"
                                                                    value="{{ $value }}"
                                                                    @if ($row === 'pd') x-on:input="autoNext($event.target)" @endif
                                                                    x-on:change="$wire.saveSite({{ $t }}, '{{ $code }}', '{{ $field }}', $event.target.value)">
                                                            @else
                                                                <span class="font-num {{ $row === 'cal' ? 'text-ink-2' : $tone }}">{{ $value ?? '' }}</span>
                                                            @endif
                                                        </td>
                                                    @endforeach
                                                @endforeach
                                            </tr>
                                            @if ($isInput)
                                                @php $r++; @endphp
                                            @endif
                                        @endif
                                    @endforeach
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endforeach

            <p class="flex flex-wrap items-center gap-x-4 gap-y-1 px-1 text-xs text-mute">
                <span class="inline-flex items-center gap-1.5"><span class="inline-block h-0.5 w-5 bg-info"></span>Margen gingival</span>
                <span class="inline-flex items-center gap-1.5"><span class="inline-block h-0.5 w-5 bg-danger"></span>Fondo de bolsa (NIC)</span>
                @if ($other)
                    <span class="inline-flex items-center gap-1.5"><span class="inline-block w-5 border-t-2 border-dashed border-mute"></span>Fondo de bolsa del {{ $other->recorded_on->format('d/m/Y') }}</span>
                @endif
                <span class="inline-flex items-center gap-1.5"><span class="inline-block h-3 w-3 rounded-full bg-danger"></span>Sangrado</span>
                <span class="inline-flex items-center gap-1.5"><span class="inline-block h-3 w-3 rounded-full bg-info"></span>Placa</span>
                <span class="inline-flex items-center gap-1.5"><span class="inline-block h-3 w-3 rounded-full bg-warn"></span>Supuración</span>
                <span>Línea base = límite amelocementario; guías cada 5 mm.</span>
            </p>
        </div>

        {{-- Notas --}}
        <div class="card space-y-3 p-5">
            <h3 class="text-sm font-semibold uppercase tracking-wide text-mute">Notas del examen</h3>
            @if ($editable)
                <textarea wire:model="notes" rows="3" maxlength="{{ \App\Services\PeriodontogramService::NOTES_MAX }}"
                    class="block w-full rounded-md border border-line-field bg-card px-3 py-2 text-sm text-ink focus:ring-accent"
                    aria-label="Notas del examen"></textarea>
                <button type="button" class="btn-outline" wire:click="saveNotes">Guardar notas</button>
            @else
                <p class="whitespace-pre-line text-sm text-ink">{{ $snapshot->notes ?: 'Sin notas.' }}</p>
            @endif
        </div>

        {{-- Comparación --}}
        <div class="card space-y-4 p-5">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <h3 class="text-sm font-semibold uppercase tracking-wide text-mute">Comparar con otro examen</h3>
                <div>
                    <label for="perio-compare" class="field-label">Examen</label>
                    <select id="perio-compare" wire:model.live="compareId" class="field h-10 w-64">
                        <option value="">Sin comparación</option>
                        @foreach ($history as $h)
                            @if ($h->id !== $snapshot->id)
                                <option value="{{ $h->id }}">{{ $h->recorded_on->format('d/m/Y') }} · {{ $h->status->label() }}</option>
                            @endif
                        @endforeach
                    </select>
                </div>
            </div>

            @if ($comparison)
                <p class="text-sm text-ink-2">
                    Del <span class="font-num">{{ $comparison['from']->recorded_on->format('d/m/Y') }}</span>
                    al <span class="font-num">{{ $comparison['to']->recorded_on->format('d/m/Y') }}</span>.
                    Diferencia positiva = empeoró.
                </p>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-line text-left text-xs text-mute">
                                <th scope="col" class="py-2 pr-3 font-medium">Índice</th>
                                <th scope="col" class="py-2 pr-3 text-right font-medium">Antes</th>
                                <th scope="col" class="py-2 pr-3 text-right font-medium">Después</th>
                                <th scope="col" class="py-2 text-right font-medium">Diferencia</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($comparison['indices'] as $key => $row)
                                @php $delta = $row['delta']; @endphp
                                <tr class="border-b border-line">
                                    <td class="py-2 pr-3 text-ink">{{ $indexLabels[$key][0] }}</td>
                                    <td class="py-2 pr-3 text-right font-num text-ink">{{ $fmt($row['from'], 2) }}{{ $row['from'] !== null ? ' '.$indexLabels[$key][1] : '' }}</td>
                                    <td class="py-2 pr-3 text-right font-num text-ink">{{ $fmt($row['to'], 2) }}{{ $row['to'] !== null ? ' '.$indexLabels[$key][1] : '' }}</td>
                                    <td class="py-2 text-right font-num font-semibold {{ $delta === null || $delta == 0 ? 'text-ink' : ($delta > 0 ? 'text-danger' : 'text-ok') }}">
                                        {{ $delta === null ? '—' : ($delta > 0 ? '+' : '').$fmt($delta, 2) }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <p class="mb-1 text-sm font-medium text-danger">Sitios que empeoraron ({{ count($comparison['worsened']) }})</p>
                        @forelse (array_slice($comparison['worsened'], 0, 20) as $s)
                            <p class="font-num text-sm text-ink">{{ $s['tooth'] }} {{ $s['site'] }}: {{ $s['from'] }} → {{ $s['to'] }} mm (+{{ $s['delta'] }})</p>
                        @empty
                            <p class="text-sm text-mute">Ninguno.</p>
                        @endforelse
                    </div>
                    <div>
                        <p class="mb-1 text-sm font-medium text-ok">Sitios que mejoraron ({{ count($comparison['improved']) }})</p>
                        @forelse (array_slice($comparison['improved'], 0, 20) as $s)
                            <p class="font-num text-sm text-ink">{{ $s['tooth'] }} {{ $s['site'] }}: {{ $s['from'] }} → {{ $s['to'] }} mm ({{ $s['delta'] }})</p>
                        @empty
                            <p class="text-sm text-mute">Ninguno.</p>
                        @endforelse
                    </div>
                </div>
            @elseif ($history->count() < 2)
                <p class="text-sm text-mute">Se necesita al menos otro examen para comparar.</p>
            @endif
        </div>
    @endif

    {{-- Historial --}}
    @if ($history->isNotEmpty())
        <div class="card p-5">
            <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-mute">Historial de exámenes</h3>
            <ul class="divide-y divide-line">
                @foreach ($history as $h)
                    @php $hi = $h->isDraft() ? null : $h->indices; @endphp
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <button type="button" wire:click="selectSnapshot({{ $h->id }})"
                            class="text-left text-sm {{ $snapshot && $snapshot->id === $h->id ? 'font-semibold text-accent' : 'text-ink' }}"
                            @if ($snapshot && $snapshot->id === $h->id) aria-current="true" @endif>
                            <span class="font-num">{{ $h->recorded_on->format('d/m/Y') }}</span> · {{ $h->status->label() }}
                            @if ($h->recorder)
                                · {{ $h->recorder->name }}
                            @endif
                        </button>
                        @if ($hi)
                            <span class="font-num text-xs text-mute">BoP {{ $fmt($hi['bop_pct'] ?? null) }}% · IP {{ $fmt($hi['pi_pct'] ?? null) }}% · {{ $hi['sites_4mm'] ?? 0 }} sitios ≥ 4 mm</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</div>

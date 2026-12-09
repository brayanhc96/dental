<?php

use App\Models\OrthoCase;
use App\Services\OrthodonticsService;
use App\Support\OrthoCatalog;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

/*
 * Bandeja de ortodoncia (réplica DentalPin `/orthodontics`): pestañas Activos, Control vencido,
 * Sin próximo control y Finalizados; la ficha del caso se abre al lado (?caso=). Catálogos de chips
 * (arcos y procedimientos) editables con `orthodontics.settings.manage`.
 */
new #[Layout('layouts.app')] class extends Component
{
    #[Url(as: 'pestana', history: true)]
    public string $tab = 'active';

    #[Url(as: 'caso', history: true)]
    public ?int $selectedId = null;

    public bool $showSettings = false;

    public string $editWires = '';

    public string $editProcedures = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('orthodontics.cases.read'), 403);

        if (! in_array($this->tab, OrthodonticsService::INBOX_TABS, true)) {
            $this->tab = 'active';
        }
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, OrthodonticsService::INBOX_TABS, true) ? $tab : 'active';
        $this->selectedId = null;
    }

    public function select(int $id): void
    {
        $this->selectedId = OrthoCase::query()->findOrFail($id)->id;
    }

    #[On('ortho-case-updated')]
    public function refreshList(): void
    {
        // La lista se vuelve a calcular en with().
    }

    public function openSettings(OrthodonticsService $service): void
    {
        abort_unless(auth()->user()?->can('orthodontics.settings.manage'), 403);

        $settings = $service->settings();
        $this->editWires = implode("\n", $settings->wires);
        $this->editProcedures = implode("\n", array_map(fn (string $p) => OrthoCatalog::procedureLabel($p), $settings->procedures));
        $this->resetErrorBag();
        $this->showSettings = true;
    }

    public function saveSettings(OrthodonticsService $service): void
    {
        abort_unless(auth()->user()?->can('orthodontics.settings.manage'), 403);

        try {
            $service->updateSettings($this->editWires, $this->editProcedures);
        } catch (ValidationException $e) {
            $this->setErrorBag(collect($e->errors())->mapWithKeys(fn (array $m, string $k) => ['settings.'.$k => $m])->all());

            return;
        }

        $this->showSettings = false;
        session()->flash('status', 'Catálogos guardados.');
    }

    public function with(OrthodonticsService $service): array
    {
        $cases = $service->cases();
        $stats = $service->annotate($cases);
        $rows = $service->filterInbox($cases, $stats, $this->tab);

        if ($this->selectedId !== null && ! $cases->contains('id', $this->selectedId)) {
            $this->selectedId = null;
        }

        return [
            'rows' => $rows,
            'stats' => $stats,
            'counts' => collect(OrthodonticsService::INBOX_TABS)->mapWithKeys(fn (string $t) => [$t => $service->filterInbox($cases, $stats, $t)->count()])->all(),
            'tabs' => ['active' => 'Activos', 'overdue' => 'Control vencido', 'unscheduled' => 'Sin próximo control', 'finished' => 'Finalizados'],
            'canSettings' => (bool) auth()->user()?->can('orthodontics.settings.manage'),
            'today' => \App\Support\ClinicClock::today(),
        ];
    }
}; ?>

<div>
    <x-page-header title="Ortodoncia" subtitle="Casos con controles mensuales, arcos y fotos de evolución.">
        @if ($canSettings)
            <x-slot:actions>
                <button type="button" class="btn-outline" wire:click="openSettings" data-testid="ortho-catalogos">
                    <i class="ph-duotone ph-sliders-horizontal" aria-hidden="true"></i> Catálogos de chips
                </button>
            </x-slot:actions>
        @endif
    </x-page-header>

    @if (session('status'))
        <p class="mb-4 rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif

    @if ($showSettings && $canSettings)
        <form wire:submit="saveSettings" class="card mb-4 grid gap-3 p-4 sm:grid-cols-2" aria-label="Catálogos de chips" novalidate>
            <x-textarea name="settings.wires" label="Arcos (uno por línea)" rows="8" wire:model="editWires" />
            <x-textarea name="settings.procedures" label="Procedimientos (uno por línea)" rows="8" wire:model="editProcedures" />
            <div class="flex gap-2 sm:col-span-2">
                <button type="submit" class="btn-primary" data-testid="ortho-guardar-catalogos">Guardar catálogos</button>
                <button type="button" class="btn-outline" wire:click="$set('showSettings', false)">Cerrar</button>
            </div>
        </form>
    @endif

    <div class="grid gap-4 nav:grid-cols-[320px_1fr]">
        <section aria-label="Casos de ortodoncia">
            <div class="mb-3 flex flex-wrap gap-1" role="tablist" aria-label="Vista">
                @foreach ($tabs as $key => $label)
                    <button type="button" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" wire:click="setTab('{{ $key }}')" data-testid="ortho-tab-{{ $key }}"
                            @class(['rounded-full border px-3 py-1 text-xs font-medium', 'border-accent bg-accent text-white' => $tab === $key, 'border-line bg-card text-ink hover:bg-accent-50' => $tab !== $key])>
                        {{ $label }} <span class="tabular-nums">({{ $counts[$key] }})</span>
                    </button>
                @endforeach
            </div>

            @if ($rows->isEmpty())
                <div class="card"><x-empty-state icon="ph-smiley" title="No hay casos en esta vista." /></div>
            @else
                <ul class="space-y-2" data-testid="ortho-lista">
                    @foreach ($rows as $row)
                        @php($due = $stats[$row->id]['next_due'])
                        <li wire:key="ortho-caso-{{ $row->id }}">
                            <button type="button" wire:click="select({{ $row->id }})"
                                    @class([
                                        'card block w-full px-3 py-2.5 text-left hover:bg-accent-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent',
                                        'bg-accent-50 ring-1 ring-accent' => $row->id === $selectedId,
                                    ])
                                    @if ($row->id === $selectedId) aria-current="true" @endif>
                                <span class="block truncate text-sm font-medium text-ink">{{ $row->patient?->full_name ?? '—' }}</span>
                                <span class="block text-xs text-mute">
                                    {{ $row->appliance_type->label() }} · {{ $row->status->label() }}
                                    @if ($due) · Próximo control: <span @class(['tabular-nums', 'font-semibold text-danger' => ! $row->status->isTerminal() && $due->lt($today)])>{{ $due->format('d/m/Y') }}</span>@endif
                                </span>
                            </button>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <div>
            @if ($selectedId)
                <div class="mb-2 text-right">
                    @php($sel = $rows->firstWhere('id', $selectedId) ?? \App\Models\OrthoCase::query()->with('patient')->find($selectedId))
                    @if ($sel?->patient)
                        <a href="{{ route('patients.orthodontics', $sel->patient) }}" wire:navigate class="text-xs text-accent hover:underline">Ver en la ficha de {{ $sel->patient->full_name }}</a>
                    @endif
                </div>
                <livewire:orthodontics.case-sheet :case-id="$selectedId" :key="'ortho-sheet-'.$selectedId" />
            @else
                <p class="card p-5 text-sm text-mute">Elige un caso para ver su ficha.</p>
            @endif
        </div>
    </div>
</div>

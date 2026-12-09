<?php

use App\Reports\ReportRange;
use App\Services\AccountingExportService;
use App\Support\ClinicClock;
use App\Support\Money;
use App\Support\MoneyFormatter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

/**
 * Exportación para el contador (réplica de accounting_export de DentalPin).
 * Sin facturas electrónicas (SUNAT pendiente): ZIP con cobros.csv + gastos.csv.
 */
new #[Layout('layouts.app')] class extends Component
{
    #[Url(as: 'desde', history: true)]
    public string $from = '';

    #[Url(as: 'hasta', history: true)]
    public string $to = '';

    #[Url(as: 'periodo', history: true)]
    public string $preset = 'mes-anterior';

    /** @var list<string> */
    public array $estado = ['vigente', 'anulado'];

    public string $separador = 'coma';

    /** @var array{payment_count: int, expense_count: int, total_payments: string, total_expenses: string, sample_payments: list<array<string, string>>, sample_expenses: list<array<string, string>>}|null */
    public ?array $preview = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('accounting_export.export.read'), 403);

        if ($this->from === '' || $this->to === '') {
            $this->applyPreset('mes-anterior');
        }
    }

    public function updatedPreset(string $value): void
    {
        if ($value !== 'personalizado') {
            $this->applyPreset($value);
        }

        $this->preview = null;
    }

    public function updatedFrom(): void
    {
        $this->preset = 'personalizado';
        $this->preview = null;
    }

    public function updatedTo(): void
    {
        $this->preset = 'personalizado';
        $this->preview = null;
    }

    public function updatedEstado(): void
    {
        $this->preview = null;
    }

    private function applyPreset(string $preset): void
    {
        $today = ClinicClock::today();

        [$from, $to] = match ($preset) {
            'mes-actual' => [$today->copy()->startOfMonth(), $today],
            'mes-anterior' => [
                $today->copy()->subMonthNoOverflow()->startOfMonth(),
                $today->copy()->subMonthNoOverflow()->endOfMonth(),
            ],
            'trimestre-actual' => $this->quarterRange($today, 0),
            'trimestre-anterior' => $this->quarterRange($today, -1),
            'anio' => [$today->copy()->startOfYear(), $today],
            default => [null, null],
        };

        if ($from !== null && $to !== null) {
            $this->from = $from->toDateString();
            $this->to = $to->toDateString();
        }
    }

    /** @return array{0: \Carbon\CarbonImmutable, 1: \Carbon\CarbonImmutable} */
    private function quarterRange(\Carbon\CarbonImmutable $today, int $offset): array
    {
        $month = $today->month;
        $qStartMonth = (int) (floor(($month - 1) / 3) * 3 + 1);
        $from = $today->copy()->month($qStartMonth)->startOfMonth()->addMonths($offset * 3);

        return [$from, $from->copy()->addMonths(2)->endOfMonth()];
    }

    public function runPreview(AccountingExportService $export): void
    {
        $this->resetErrorBag('range');

        $error = ReportRange::error($this->from, $this->to);
        if ($error !== null) {
            $this->addError('range', (string) $error);

            return;
        }

        $statuses = AccountingExportService::statuses($this->estado);
        $data = $export->preview($this->from, $this->to, $statuses);

        $mapRow = function (array $row): array {
            $mapped = [];
            foreach ($row as $key => $value) {
                $mapped[$key] = $value instanceof Money ? MoneyFormatter::format($value) : (string) $value;
            }

            return $mapped;
        };

        $this->preview = [
            'payment_count' => $data['payment_count'],
            'expense_count' => $data['expense_count'],
            'total_payments' => MoneyFormatter::format($data['total_payments']),
            'total_expenses' => MoneyFormatter::format($data['total_expenses']),
            'sample_payments' => array_map($mapRow, $data['sample_payments']),
            'sample_expenses' => array_map($mapRow, $data['sample_expenses']),
        ];
    }

    public function with(): array
    {
        $canRun = (bool) auth()->user()?->can('accounting_export.export.run');
        $downloadUrl = null;

        if ($this->preview !== null && $canRun && ReportRange::error($this->from, $this->to) === null) {
            $downloadUrl = route('accounting-export.run', [
                'desde' => $this->from,
                'hasta' => $this->to,
                'estado' => $this->estado,
                'separador' => $this->separador,
            ]);
        }

        return [
            'canRun' => $canRun,
            'downloadUrl' => $downloadUrl,
            'presets' => [
                'mes-actual' => 'Mes actual',
                'mes-anterior' => 'Mes anterior',
                'trimestre-actual' => 'Trimestre actual',
                'trimestre-anterior' => 'Trimestre anterior',
                'anio' => 'Año en curso',
                'personalizado' => 'Personalizado',
            ],
        ];
    }
}; ?>

<div>
    <x-page-header title="Exportar para el contador" subtitle="Descarga cobros y gastos del periodo en un ZIP (cobros.csv y gastos.csv) para enviarlo a tu contador." :back="route('reports.index')" />

    <section class="card mb-4 p-4" aria-label="Filtros de exportación">
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <label for="export-preset" class="field-label">Periodo</label>
                <select id="export-preset" wire:model.live="preset" class="field">
                    @foreach ($presets as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            @if ($preset === 'personalizado')
                <div>
                    <label for="export-desde" class="field-label">Desde</label>
                    <input id="export-desde" type="date" wire:model.live="from" class="field">
                </div>
                <div>
                    <label for="export-hasta" class="field-label">Hasta</label>
                    <input id="export-hasta" type="date" wire:model.live="to" class="field">
                </div>
            @else
                <div class="sm:col-span-2 flex items-end text-sm text-mute">
                    <p>{{ \Carbon\CarbonImmutable::parse($from)->format('d/m/Y') }} – {{ \Carbon\CarbonImmutable::parse($to)->format('d/m/Y') }}</p>
                </div>
            @endif
        </div>

        <div class="mt-4 flex flex-wrap gap-4 text-sm">
            <fieldset class="flex flex-wrap gap-3">
                <legend class="sr-only">Estado</legend>
                <span class="w-full text-xs font-semibold uppercase tracking-wide text-mute">Estado</span>
                <label class="inline-flex items-center gap-2"><input type="checkbox" wire:model.live="estado" value="vigente" class="size-4 accent-accent"> Vigente</label>
                <label class="inline-flex items-center gap-2"><input type="checkbox" wire:model.live="estado" value="anulado" class="size-4 accent-accent"> Anulado</label>
            </fieldset>
            <fieldset>
                <legend class="text-xs font-semibold uppercase tracking-wide text-mute">Separador CSV (Excel)</legend>
                <div class="mt-1 flex flex-wrap gap-3">
                    <label class="inline-flex items-center gap-2"><input type="radio" wire:model.live="separador" value="coma" class="accent-accent"> Coma (.)</label>
                    <label class="inline-flex items-center gap-2"><input type="radio" wire:model.live="separador" value="puntoycoma" class="accent-accent"> Punto y coma (,)</label>
                </div>
            </fieldset>
        </div>

        @error('range')<p class="field-error mt-3" role="alert">{{ $message }}</p>@enderror

        <div class="mt-4 flex flex-wrap gap-2">
            <button type="button" class="btn-outline" wire:click="runPreview" wire:loading.attr="disabled" wire:target="runPreview" data-testid="previsualizar-exportacion">Previsualizar</button>
            @if ($downloadUrl !== null && $canRun)
                <a href="{{ $downloadUrl }}" class="btn-primary" data-testid="descargar-exportacion">Descargar ZIP</a>
            @else
                <button type="button" class="btn-primary opacity-50" disabled title="Primero previsualiza el periodo">Descargar ZIP</button>
            @endif
        </div>
    </section>

    @if ($preview !== null)
        <section class="space-y-4" data-testid="vista-previa-exportacion">
            <div class="grid grid-cols-2 gap-2 nav:grid-cols-4">
                <div class="card p-3 text-center">
                    <p class="text-xs text-mute">Cobros</p>
                    <p class="text-2xl font-bold tabular-nums text-ink">{{ $preview['payment_count'] }}</p>
                </div>
                <div class="card p-3 text-center">
                    <p class="text-xs text-mute">Gastos</p>
                    <p class="text-2xl font-bold tabular-nums text-ink">{{ $preview['expense_count'] }}</p>
                </div>
                <div class="card p-3 text-center">
                    <p class="text-xs text-mute">Total cobros vigentes</p>
                    <p class="text-2xl font-bold tabular-nums text-ok">{{ $preview['total_payments'] }}</p>
                </div>
                <div class="card p-3 text-center">
                    <p class="text-xs text-mute">Total gastos vigentes</p>
                    <p class="text-2xl font-bold tabular-nums text-ok">{{ $preview['total_expenses'] }}</p>
                </div>
            </div>

            @if ($preview['sample_payments'] !== [])
                <div class="card overflow-x-auto p-4">
                    <h2 class="text-sm font-semibold text-ink">Muestra de cobros</h2>
                    <table class="mt-2 w-full min-w-[640px] text-left text-sm">
                        <caption class="sr-only">Muestra de cobros a exportar</caption>
                        <thead class="border-b border-line text-xs uppercase tracking-wide text-mute">
                            <tr>
                                <th scope="col" class="px-2 py-2">Número</th>
                                <th scope="col" class="px-2 py-2">Fecha</th>
                                <th scope="col" class="px-2 py-2">Paciente</th>
                                <th scope="col" class="px-2 py-2 text-right">Importe</th>
                                <th scope="col" class="px-2 py-2">Estado</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($preview['sample_payments'] as $row)
                                <tr class="border-b border-line last:border-0">
                                    <td class="px-2 py-2 text-ink">{{ $row['numero'] }}</td>
                                    <td class="px-2 py-2 tabular-nums text-ink-2">{{ $row['fecha_pago'] }}</td>
                                    <td class="px-2 py-2 text-ink">{{ $row['paciente'] }}</td>
                                    <td class="px-2 py-2 text-right tabular-nums text-ink">{{ $row['importe'] }}</td>
                                    <td class="px-2 py-2 text-ink-2">{{ $row['estado'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if ($preview['sample_expenses'] !== [])
                <div class="card overflow-x-auto p-4">
                    <h2 class="text-sm font-semibold text-ink">Muestra de gastos</h2>
                    <table class="mt-2 w-full min-w-[640px] text-left text-sm">
                        <caption class="sr-only">Muestra de gastos a exportar</caption>
                        <thead class="border-b border-line text-xs uppercase tracking-wide text-mute">
                            <tr>
                                <th scope="col" class="px-2 py-2">Fecha</th>
                                <th scope="col" class="px-2 py-2">Rubro</th>
                                <th scope="col" class="px-2 py-2">Descripción</th>
                                <th scope="col" class="px-2 py-2 text-right">Importe</th>
                                <th scope="col" class="px-2 py-2">Estado</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($preview['sample_expenses'] as $row)
                                <tr class="border-b border-line last:border-0">
                                    <td class="px-2 py-2 tabular-nums text-ink-2">{{ $row['fecha'] }}</td>
                                    <td class="px-2 py-2 text-ink">{{ $row['rubro'] }}</td>
                                    <td class="px-2 py-2 text-ink-2">{{ $row['descripcion'] }}</td>
                                    <td class="px-2 py-2 text-right tabular-nums text-ink">{{ $row['importe'] }}</td>
                                    <td class="px-2 py-2 text-ink-2">{{ $row['estado'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endif
</div>
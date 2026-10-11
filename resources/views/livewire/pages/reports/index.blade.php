<?php

use App\Reports\MonthlySummary;
use App\Support\ClinicClock;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    #[Url(as: 'desde', history: true)]
    public string $from = '';

    #[Url(as: 'hasta', history: true)]
    public string $to = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('reports.view'), 403);

        $today = ClinicClock::today();
        $this->from = $this->from !== '' ? $this->from : $today->startOfMonth()->toDateString();
        $this->to = $this->to !== '' ? $this->to : $today->toDateString();
    }

    private function rangeError(): ?string
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->from) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->to)) {
            return 'Las fechas no son válidas.';
        }

        if ($this->from > $this->to) {
            return 'La fecha "desde" es posterior a "hasta".';
        }

        return null;
    }

    public function with(): array
    {
        $error = $this->rangeError();
        $withIncome = auth()->user()?->can('payments.view') ?? false;

        return [
            'error' => $error,
            'withIncome' => $withIncome,
            'summary' => $error ? null : app(MonthlySummary::class)->run($this->from, $this->to, $withIncome),
        ];
    }
}; ?>

<div class="space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-ink">Reportes</h1>
            <p class="text-sm text-mute">Ingresos, citas y presupuestos por período (fechas de Lima).</p>
        </div>
        @if (! $error)
            <a href="{{ route('reports.export', ['desde' => $from, 'hasta' => $to]) }}" class="btn-outline">Descargar CSV</a>
        @endif
    </header>

    <form class="card grid gap-4 p-5 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
        <x-input name="from" type="date" label="Desde" wire:model.live="from" />
        <x-input name="to" type="date" label="Hasta" wire:model.live="to" />
    </form>

    @if ($error)
        <p class="card p-4 text-sm text-danger" role="alert">{{ $error }}</p>
    @else
        <div class="grid gap-4 md:grid-cols-3">
            <section class="card p-5" aria-labelledby="income-title">
                <h2 id="income-title" class="mb-3 text-sm font-semibold uppercase tracking-wide text-mute">Ingresos</h2>
                @if (! $withIncome)
                    <p class="text-sm text-mute">Sin permiso para ver cobros.</p>
                @else
                    <p class="text-3xl font-semibold tabular-nums text-ink">{{ \App\Support\MoneyFormatter::format($summary['income']['total']) }}</p>
                    <p class="mt-1 text-sm text-mute">{{ $summary['income']['count'] }} cobros vigentes</p>
                @endif
            </section>

            <section class="card p-5" aria-labelledby="quotes-title">
                <h2 id="quotes-title" class="mb-3 text-sm font-semibold uppercase tracking-wide text-mute">Presupuestos</h2>
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between"><dt class="text-mute">Enviados</dt><dd class="tabular-nums text-ink">{{ $summary['quotes']['sent'] }}</dd></div>
                    <div class="flex justify-between"><dt class="text-mute">Aceptados</dt><dd class="tabular-nums text-ink">{{ $summary['quotes']['accepted'] }}</dd></div>
                </dl>
            </section>

            <section class="card p-5" aria-labelledby="appointments-title">
                <h2 id="appointments-title" class="mb-3 text-sm font-semibold uppercase tracking-wide text-mute">Citas por estado</h2>
                @if (empty($summary['appointments']))
                    <p class="text-sm text-mute">No hay citas en el período.</p>
                @else
                    <dl class="space-y-2 text-sm">
                        @foreach ($summary['appointments'] as $row)
                            <div class="flex justify-between gap-2"><dt class="text-mute">{{ $row['status'] }}</dt><dd class="tabular-nums text-ink">{{ $row['count'] }}</dd></div>
                        @endforeach
                    </dl>
                @endif
            </section>
        </div>
    @endif
</div>

<?php

use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\Room;
use App\Models\User;
use App\Reports\CrossReport;
use App\Reports\MonthlySummary;
use App\Reports\ReportRange;
use App\Reports\ReportSections;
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

    // Módulo reports (2026-12-04): pestañas del reporte cruzado y filtros de agenda.
    #[Url(as: 'seccion', history: true)]
    public string $section = ReportSections::SUMMARY;

    #[Url(as: 'odontologo', history: true)]
    public string $dentist = '';

    #[Url(as: 'consultorio', history: true)]
    public string $room = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('reports.view'), 403);

        $today = ClinicClock::today();
        $this->from = $this->from !== '' ? $this->from : $today->startOfMonth()->toDateString();
        $this->to = $this->to !== '' ? $this->to : $today->toDateString();

        if (! ReportSections::allows(auth()->user(), $this->section)) {
            $this->section = ReportSections::SUMMARY;
        }
    }

    public function showSection(string $section): void
    {
        $this->section = ReportSections::allows(auth()->user(), $section) ? $section : ReportSections::SUMMARY;
    }

    /** Atajos de rango (fechas de Lima). */
    public function preset(string $preset): void
    {
        $today = ClinicClock::today();
        [$from, $to] = match ($preset) {
            'mes' => [$today->startOfMonth(), $today],
            'mes-anterior' => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()],
            '30-dias' => [$today->subDays(29), $today],
            'anio' => [$today->startOfYear(), $today],
            default => [null, null],
        };

        if ($from !== null) {
            $this->from = $from->toDateString();
            $this->to = $to->toDateString();
        }
    }

    private function intFilter(string $value): ?int
    {
        return ctype_digit($value) && (int) $value > 0 ? (int) $value : null;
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
        $user = auth()->user();
        $section = ReportSections::allows($user, $this->section) ? $this->section : ReportSections::SUMMARY;
        $isSummary = $section === ReportSections::SUMMARY;
        // Pestañas nuevas: además del formato, la fecha debe existir (p. ej. 31/02 → aviso, no error 500).
        $error ??= $isSummary ? null : ReportRange::error($this->from, $this->to);

        $dentistId = $this->intFilter($this->dentist);
        $roomId = $this->intFilter($this->room);

        return [
            'error' => $error,
            'withIncome' => $withIncome,
            'summary' => ($error || ! $isSummary) ? null : app(MonthlySummary::class)->run($this->from, $this->to, $withIncome),
            'activeSection' => $section,
            'sections' => ReportSections::visibleTo($user),
            'data' => ($error || $isSummary) ? null : app(CrossReport::class)->build(
                $section,
                ReportRange::make($this->from, $this->to),
                $dentistId,
                $roomId,
                $user?->can('reports.operational.read') ?? false,
            ),
            'dentists' => $section === 'agenda' ? User::query()
                ->where(fn ($q) => $q->role(UserRole::Dentist->value)->orWhereIn('id', Appointment::query()->select('dentist_id')->distinct()))
                ->orderBy('name')->pluck('name', 'id') : collect(),
            'rooms' => $section === 'agenda' ? Room::query()->orderBy('name')->pluck('name', 'id') : collect(),
            'exportParams' => array_filter([
                'desde' => $this->from,
                'hasta' => $this->to,
                'seccion' => $isSummary ? null : $section,
                'odontologo' => $section === 'agenda' ? $dentistId : null,
                'consultorio' => $section === 'agenda' ? $roomId : null,
            ]),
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
            <a href="{{ route('reports.export', $exportParams) }}" class="btn-outline" data-testid="exportar-csv">Descargar CSV</a>
        @endif
    </header>

    @if (count($sections) > 1)
        <nav class="flex flex-wrap gap-2" aria-label="Tipos de reporte">
            @foreach ($sections as $slug => $label)
                <button type="button" wire:click="showSection('{{ $slug }}')"
                        @if ($activeSection === $slug) aria-current="page" @endif
                        class="{{ $activeSection === $slug ? 'btn-primary' : 'btn-outline' }} text-sm">{{ $label }}</button>
            @endforeach
        </nav>
    @endif

    <form class="card grid gap-4 p-5 sm:grid-cols-[1fr_1fr_auto] sm:items-end" wire:submit.prevent>
        <x-input name="from" type="date" label="Desde" wire:model.live="from" />
        <x-input name="to" type="date" label="Hasta" wire:model.live="to" />
        <div class="flex flex-wrap gap-2 sm:col-span-3" role="group" aria-label="Rangos rápidos">
            <button type="button" class="btn-ghost text-sm" wire:click="preset('mes')">Este mes</button>
            <button type="button" class="btn-ghost text-sm" wire:click="preset('mes-anterior')">Mes anterior</button>
            <button type="button" class="btn-ghost text-sm" wire:click="preset('30-dias')">Últimos 30 días</button>
            <button type="button" class="btn-ghost text-sm" wire:click="preset('anio')">Este año</button>
        </div>
        @if ($activeSection === 'agenda')
            <x-select name="dentist" label="Odontólogo" wire:model.live="dentist" placeholder="Todos">
                @foreach ($dentists as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </x-select>
            <x-select name="room" label="Consultorio" wire:model.live="room" placeholder="Todos">
                @foreach ($rooms as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </x-select>
        @endif
    </form>

    @if ($error)
        <p class="card p-4 text-sm text-danger" role="alert">{{ $error }}</p>
    @elseif ($activeSection !== 'resumen')
        @include('reports.partials.'.$activeSection, ['data' => $data, 'from' => $from, 'to' => $to])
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

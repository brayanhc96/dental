<?php

use App\Enums\UserRole;
use App\Models\User;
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

    #[Url(as: 'profesional', history: true)]
    public string $dentistId = '';

    public function mount(): void
    {
        $user = auth()->user();
        abort_unless($user?->can('reports.view'), 403);

        $today = ClinicClock::today();
        $this->from = $this->from !== '' ? $this->from : $today->startOfMonth()->toDateString();
        $this->to = $this->to !== '' ? $this->to : $today->toDateString();

        if (! $user->can('reports.view_all') && ! $user->can('appointments.view_all')) {
            $this->dentistId = (string) $user->id;
        }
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

    private function resolvedDentistId(): ?int
    {
        if ($this->dentistId === '') {
            return null;
        }

        if (! ctype_digit($this->dentistId)) {
            return null;
        }

        return (int) $this->dentistId;
    }

    public function with(): array
    {
        $user = auth()->user();
        $error = $this->rangeError();
        $withIncome = $user?->can('payments.view') ?? false;
        $withDebt = ($user?->can('reports.view_all') ?? false) && $withIncome;
        $canPickDentist = ($user?->can('reports.view_all') ?? false) || ($user?->can('appointments.view_all') ?? false);

        $dentists = $canPickDentist
            ? User::query()->role(UserRole::Dentist->value)->where('is_active', true)->orderBy('name')->get(['id', 'name'])
            : collect();

        return [
            'error' => $error,
            'withIncome' => $withIncome,
            'withDebt' => $withDebt,
            'canPickDentist' => $canPickDentist,
            'dentists' => $dentists,
            'summary' => $error ? null : app(MonthlySummary::class)->run(
                $this->from,
                $this->to,
                $withIncome,
                $withDebt,
                $this->resolvedDentistId(),
                $user,
            ),
            'exportQuery' => [
                'desde' => $this->from,
                'hasta' => $this->to,
                'profesional' => $this->dentistId !== '' ? $this->dentistId : null,
            ],
        ];
    }
}; ?>

<div class="space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-ink">Reportes</h1>
            <p class="text-sm text-mute">Ingresos, agenda, presupuestos, tratamientos, pacientes y recalls (fechas de Lima).</p>
        </div>
        @if (! $error)
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('reports.export', $exportQuery) }}" class="btn-outline">CSV</a>
                <a href="{{ route('reports.export.excel', $exportQuery) }}" class="btn-outline">Excel</a>
            </div>
        @endif
    </header>

    <form class="card grid gap-4 p-5 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_1fr_auto] sm:items-end">
        <x-input name="from" type="date" label="Desde" wire:model.live="from" />
        <x-input name="to" type="date" label="Hasta" wire:model.live="to" />
        @if ($canPickDentist)
            <x-select name="dentistId" label="Profesional" wire:model.live="dentistId" placeholder="Todos">
                @foreach ($dentists as $dentist)
                    <option value="{{ $dentist->id }}">{{ $dentist->name }}</option>
                @endforeach
            </x-select>
        @endif
    </form>

    @if ($error)
        <p class="card p-4 text-sm text-danger" role="alert">{{ $error }}</p>
    @else
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <section class="card p-5 xl:col-span-1" aria-labelledby="income-title">
                <h2 id="income-title" class="mb-3 text-sm font-semibold uppercase tracking-wide text-mute">Ingresos</h2>
                @if (! $withIncome)
                    <p class="text-sm text-mute">Sin permiso para ver cobros.</p>
                @else
                    <p class="text-3xl font-semibold tabular-nums text-ink">{{ \App\Support\MoneyFormatter::format($summary['income']['total']) }}</p>
                    <p class="mt-1 text-sm text-mute">{{ $summary['income']['count'] }} cobros vigentes</p>
                    @if (count($summary['income']['by_method']) > 0)
                        <ul class="mt-4 space-y-2" aria-label="Ingresos por método de pago">
                            @php($maxMethod = max(array_map(fn ($r) => (float) $r['total'], $summary['income']['by_method'])) ?: 1)
                            @foreach ($summary['income']['by_method'] as $row)
                                <li>
                                    <div class="flex justify-between gap-2 text-sm">
                                        <span class="text-mute">{{ $row['label'] }}</span>
                                        <span class="tabular-nums text-ink">{{ \App\Support\MoneyFormatter::format($row['total']) }}</span>
                                    </div>
                                    <div class="mt-1 h-2 overflow-hidden rounded-full bg-surface-2" role="presentation">
                                        <div class="h-full rounded-full bg-accent" style="width: {{ min(100, (int) round(100 * ((float) $row['total'] / $maxMethod))) }}%"></div>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                @endif
            </section>

            @if ($withDebt)
                <section class="card p-5" aria-labelledby="debt-title">
                    <h2 id="debt-title" class="mb-3 text-sm font-semibold uppercase tracking-wide text-mute">Deuda pendiente</h2>
                    <p class="text-3xl font-semibold tabular-nums text-ink">{{ \App\Support\MoneyFormatter::format($summary['debt']['total']) }}</p>
                    <p class="mt-1 text-sm text-mute">{{ $summary['debt']['patients'] }} pacientes con saldo</p>
                </section>
            @endif

            <section class="card p-5" aria-labelledby="quotes-title">
                <h2 id="quotes-title" class="mb-3 text-sm font-semibold uppercase tracking-wide text-mute">Presupuestos</h2>
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between"><dt class="text-mute">Emitidos</dt><dd class="tabular-nums text-ink">{{ $summary['quotes']['sent'] }}</dd></div>
                    <div class="flex justify-between"><dt class="text-mute">Aceptados</dt><dd class="tabular-nums text-ink">{{ $summary['quotes']['accepted'] }}</dd></div>
                    <div class="flex justify-between">
                        <dt class="text-mute">Conversión</dt>
                        <dd class="tabular-nums text-ink">
                            @if ($summary['quotes']['conversion_pct'] !== null)
                                {{ number_format($summary['quotes']['conversion_pct'], 1, ',', '.') }}%
                            @else
                                —
                            @endif
                        </dd>
                    </div>
                </dl>
            </section>

            <section class="card p-5 md:col-span-2" aria-labelledby="agenda-title">
                <h2 id="agenda-title" class="mb-3 text-sm font-semibold uppercase tracking-wide text-mute">Agenda</h2>
                <dl class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5 text-sm">
                    <div><dt class="text-mute">Citas</dt><dd class="text-xl font-semibold tabular-nums text-ink">{{ $summary['agenda']['total'] }}</dd></div>
                    <div><dt class="text-mute">Asistencias</dt><dd class="text-xl font-semibold tabular-nums text-ok">{{ $summary['agenda']['attended'] }}</dd></div>
                    <div><dt class="text-mute">Inasistencias</dt><dd class="text-xl font-semibold tabular-nums text-danger">{{ $summary['agenda']['no_show'] }}</dd></div>
                    <div><dt class="text-mute">Cancelaciones</dt><dd class="text-xl font-semibold tabular-nums text-ink">{{ $summary['agenda']['cancelled'] }}</dd></div>
                    <div>
                        <dt class="text-mute">Ocupación</dt>
                        <dd class="text-xl font-semibold tabular-nums text-ink">
                            @if ($summary['agenda']['occupancy_pct'] !== null)
                                {{ $summary['agenda']['occupancy_pct'] }}%
                            @else
                                —
                            @endif
                        </dd>
                    </div>
                </dl>
                @if (! empty($summary['appointments']))
                    <div class="mt-4 border-t border-border pt-4">
                        <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-mute">Por estado</p>
                        <dl class="space-y-2 text-sm">
                            @foreach ($summary['appointments'] as $row)
                                <div class="flex justify-between gap-2"><dt class="text-mute">{{ $row['status'] }}</dt><dd class="tabular-nums text-ink">{{ $row['count'] }}</dd></div>
                            @endforeach
                        </dl>
                    </div>
                @endif
            </section>

            <section class="card p-5 md:col-span-2" aria-labelledby="treatments-title">
                <h2 id="treatments-title" class="mb-3 text-sm font-semibold uppercase tracking-wide text-mute">Tratamientos realizados</h2>
                <div class="grid gap-6 lg:grid-cols-2">
                    <div>
                        <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-mute">Por servicio</p>
                        @if (empty($summary['treatments']['by_service']))
                            <p class="text-sm text-mute">Sin registros en el período.</p>
                        @else
                            @php($maxSvc = max(array_column($summary['treatments']['by_service'], 'count')) ?: 1)
                            <ul class="space-y-2 text-sm">
                                @foreach (array_slice($summary['treatments']['by_service'], 0, 8) as $row)
                                    <li>
                                        <div class="flex justify-between gap-2">
                                            <span class="truncate text-mute">{{ $row['label'] }}</span>
                                            <span class="tabular-nums text-ink">{{ $row['count'] }}</span>
                                        </div>
                                        <div class="mt-1 h-1.5 rounded-full bg-surface-2"><div class="h-full rounded-full bg-accent" style="width: {{ (int) round(100 * $row['count'] / $maxSvc) }}%"></div></div>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                    <div>
                        <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-mute">Por profesional</p>
                        @if (empty($summary['treatments']['by_dentist']))
                            <p class="text-sm text-mute">Sin atenciones completadas con servicio.</p>
                        @else
                            @php($maxDen = max(array_column($summary['treatments']['by_dentist'], 'count')) ?: 1)
                            <ul class="space-y-2 text-sm">
                                @foreach ($summary['treatments']['by_dentist'] as $row)
                                    <li>
                                        <div class="flex justify-between gap-2">
                                            <span class="truncate text-mute">{{ $row['label'] }}</span>
                                            <span class="tabular-nums text-ink">{{ $row['count'] }}</span>
                                        </div>
                                        <div class="mt-1 h-1.5 rounded-full bg-surface-2"><div class="h-full rounded-full bg-accent" style="width: {{ (int) round(100 * $row['count'] / $maxDen) }}%"></div></div>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>
            </section>

            <section class="card p-5" aria-labelledby="patients-title">
                <h2 id="patients-title" class="mb-3 text-sm font-semibold uppercase tracking-wide text-mute">Pacientes atendidos</h2>
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between"><dt class="text-mute">Nuevos</dt><dd class="tabular-nums text-ink">{{ $summary['patients']['new'] }}</dd></div>
                    <div class="flex justify-between"><dt class="text-mute">Recurrentes</dt><dd class="tabular-nums text-ink">{{ $summary['patients']['returning'] }}</dd></div>
                </dl>
            </section>

            <section class="card p-5" aria-labelledby="recalls-title">
                <h2 id="recalls-title" class="mb-3 text-sm font-semibold uppercase tracking-wide text-mute">Recalls</h2>
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between"><dt class="text-mute">Contactados</dt><dd class="tabular-nums text-ink">{{ $summary['recalls']['contacted'] }}</dd></div>
                    <div class="flex justify-between"><dt class="text-mute">Agendados</dt><dd class="tabular-nums text-ink">{{ $summary['recalls']['scheduled'] }}</dd></div>
                </dl>
            </section>
        </div>
    @endif
</div>

{{-- Reporte de cobros (módulo reports, 2026-12-04). $data = BillingReport::collections() --}}
@php($money = fn ($v) => \App\Support\MoneyFormatter::format($v))
<div class="space-y-4" data-testid="reporte-cobros">
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <section class="card p-5">
            <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-mute">Total cobrado</h2>
            <p class="text-3xl font-semibold tabular-nums text-ink">{{ $money($data['summary']['total']) }}</p>
            <p class="mt-1 text-sm text-mute">{{ $data['summary']['count'] }} cobros vigentes</p>
        </section>
        <section class="card p-5">
            <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-mute">Ticket promedio</h2>
            <p class="text-3xl font-semibold tabular-nums text-ink">{{ $money($data['summary']['average']) }}</p>
        </section>
        <section class="card p-5">
            <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-mute">Anulados</h2>
            <p class="text-3xl font-semibold tabular-nums text-ink">{{ $money($data['summary']['voided_total']) }}</p>
            <p class="mt-1 text-sm text-mute">{{ $data['summary']['voided_count'] }} cobros anulados</p>
        </section>
        <section class="card p-5">
            <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-mute">Métodos usados</h2>
            <p class="text-3xl font-semibold tabular-nums text-ink">{{ count($data['by_method']) }}</p>
        </section>
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        @include('reports.partials.table', [
            'title' => 'Por método de pago',
            'empty' => 'No hay cobros en el período.',
            'headers' => ['Método', 'Cobros', 'Monto'],
            'numeric' => [1, 2],
            'rows' => array_map(fn ($r) => [$r['label'], $r['count'], $money($r['total'])], $data['by_method']),
        ])
        @include('reports.partials.table', [
            'title' => 'Por mes',
            'empty' => 'No hay cobros en el período.',
            'headers' => ['Mes', 'Cobros', 'Monto'],
            'numeric' => [1, 2],
            'rows' => array_map(fn ($r) => [\Illuminate\Support\Carbon::createFromFormat('Y-m-d', $r['month'].'-01')->translatedFormat('F Y'), $r['count'], $money($r['total'])], $data['by_month']),
        ])
    </div>
</div>

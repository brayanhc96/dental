{{-- Gastos del período (módulo reports, 2026-12-04). $data = ExpenseReport::run() --}}
@php($money = fn ($v) => \App\Support\MoneyFormatter::format($v))
<div class="space-y-4" data-testid="reporte-gastos">
    <section class="card p-5">
        <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-mute">Gastos vigentes</h2>
        <p class="text-3xl font-semibold tabular-nums text-ink">{{ $money($data['total']) }}</p>
        <p class="mt-1 text-sm text-mute">{{ $data['count'] }} gastos (sin anulados)</p>
    </section>

    @include('reports.partials.table', [
        'title' => 'Por rubro',
        'headers' => ['Rubro', 'Gastos', 'Monto'],
        'numeric' => [1, 2],
        'rows' => array_map(fn ($r) => [$r['label'], $r['count'], $money($r['total'])], $data['by_category']),
        'empty' => 'No hay gastos en el período.',
    ])
</div>

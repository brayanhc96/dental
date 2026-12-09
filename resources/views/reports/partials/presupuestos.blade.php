{{-- Reporte de presupuestos (módulo reports, 2026-12-04). $data = BudgetReport::run() + pipeline --}}
@php($money = fn ($v) => \App\Support\MoneyFormatter::format($v))
@php($s = $data['summary'])
<div class="space-y-4" data-testid="reporte-presupuestos">
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <section class="card p-5">
            <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-mute">Creados</h2>
            <p class="text-3xl font-semibold tabular-nums text-ink">{{ $s['total_created'] }}</p>
            <p class="mt-1 text-sm text-mute">{{ $money($s['total_amount']) }} · promedio {{ $money($s['average_value']) }}</p>
        </section>
        <section class="card p-5">
            <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-mute">Aprobados</h2>
            <p class="text-3xl font-semibold tabular-nums text-ink">{{ $s['accepted_count'] }}</p>
            <p class="mt-1 text-sm text-mute">{{ $money($s['accepted_amount']) }}</p>
        </section>
        <section class="card p-5">
            <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-mute">Tasa de aceptación</h2>
            <p class="text-3xl font-semibold tabular-nums text-ink">{{ number_format($s['acceptance_rate'], 1) }} %</p>
            <p class="mt-1 text-sm text-mute">Aprobados sobre aprobados + rechazados</p>
        </section>
        <section class="card p-5">
            <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-mute">Rechazados / en curso</h2>
            <p class="text-3xl font-semibold tabular-nums text-ink">{{ $s['rejected_count'] }} / {{ $s['pending_count'] }}</p>
            <p class="mt-1 text-sm text-mute">En curso = borrador o enviado</p>
        </section>
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        @include('reports.partials.table', [
            'title' => 'Por estado',
            'empty' => 'No hay presupuestos creados en el período.',
            'headers' => ['Estado', 'Cantidad', 'Monto'],
            'numeric' => [1, 2],
            'rows' => array_map(fn ($r) => [$r['label'], $r['count'], $money($r['total'])], $data['by_status']),
        ])
        @include('reports.partials.table', [
            'title' => 'Por profesional',
            'empty' => 'No hay presupuestos creados en el período.',
            'headers' => ['Profesional', 'Cantidad', 'Monto', 'Aprobados', 'Aceptación'],
            'numeric' => [1, 2, 3, 4],
            'rows' => array_map(fn ($r) => [$r['name'], $r['count'], $money($r['total']), $r['accepted_count'], number_format($r['acceptance_rate'], 1).' %'], $data['by_professional']),
        ])
    </div>

    @include('reports.partials.table', [
        'title' => 'Tratamientos más presupuestados',
        'empty' => 'No hay tratamientos presupuestados en el período.',
        'headers' => ['Tratamiento', 'Veces', 'Cantidad', 'Monto'],
        'numeric' => [1, 2, 3],
        'rows' => array_map(fn ($r) => [$r['name'], $r['occurrences'], $r['quantity'], $money($r['total'])], $data['by_treatment']),
    ])

    @if ($data['pipeline'] !== null)
        @include('reports.partials.table', [
            'title' => 'Planes de tratamiento (situación actual)',
            'empty' => 'No hay planes de tratamiento.',
            'headers' => ['Estado', 'Planes'],
            'numeric' => [1],
            'rows' => array_map(fn ($r) => [$r['label'], $r['count']], $data['pipeline']),
        ])
    @endif
</div>

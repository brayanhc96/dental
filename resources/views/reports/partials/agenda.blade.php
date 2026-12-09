{{-- Reporte de agenda (módulo reports, 2026-12-04). $data = SchedulingReport::run() --}}
@php($s = $data['summary'])
@php($fv = $data['first_visits'])
@php($lc = $data['lifecycle'])
@php($min = fn ($v) => $v === null ? '—' : number_format($v, 1).' min')
<div class="space-y-4" data-testid="reporte-agenda">
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <section class="card p-5">
            <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-mute">Citas</h2>
            <p class="text-3xl font-semibold tabular-nums text-ink">{{ $s['total'] }}</p>
            <p class="mt-1 text-sm text-mute">con inicio en el período</p>
        </section>
        <section class="card p-5">
            <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-mute">Atendidas</h2>
            <p class="text-3xl font-semibold tabular-nums text-ink">{{ number_format($s['completion_rate'], 1) }} %</p>
            <p class="mt-1 text-sm text-mute">Canceladas {{ number_format($s['cancellation_rate'], 1) }} % · No asistió {{ number_format($s['no_show_rate'], 1) }} %</p>
        </section>
        <section class="card p-5">
            <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-mute">Primeras visitas</h2>
            <p class="text-3xl font-semibold tabular-nums text-ink">{{ $fv['new_patients'] }}</p>
            <p class="mt-1 text-sm text-mute">{{ number_format($fv['first_visit_rate'], 1) }} % de {{ $fv['total_appointments'] }} citas no canceladas</p>
        </section>
        <section class="card p-5">
            <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-mute">Espera en sala</h2>
            <p class="text-3xl font-semibold tabular-nums text-ink">{{ $min($lc['waiting']['avg']) }}</p>
            <p class="mt-1 text-sm text-mute">mediana {{ $min($lc['waiting']['median']) }} · {{ $lc['waiting']['sample'] }} citas</p>
        </section>
    </div>

    <p class="text-xs text-mute">Tasas sobre las citas ya decididas (atendidas, canceladas y no asistió).</p>

    <div class="grid gap-4 lg:grid-cols-2">
        @include('reports.partials.table', [
            'title' => 'Por estado',
            'headers' => ['Estado', 'Citas'],
            'numeric' => [1],
            'rows' => $s['total'] === 0 ? [] : array_map(fn ($r) => [$r['label'], $r['count']], $s['counts']),
            'empty' => 'No hay citas en el período.',
        ])
        @include('reports.partials.table', [
            'title' => 'Por día de la semana',
            'headers' => ['Día', 'Citas', 'Atendidas', 'Canceladas', 'No asistió'],
            'numeric' => [1, 2, 3, 4],
            'rows' => $s['total'] === 0 ? [] : array_map(fn ($r) => [$r['day'], $r['count'], $r['completed'], $r['cancelled'], $r['no_show']], $data['by_day']),
            'empty' => 'No hay citas en el período.',
        ])
    </div>

    @include('reports.partials.table', [
        'title' => 'Por odontólogo',
        'headers' => ['Odontólogo', 'Citas', 'Atendidas', 'Canceladas', 'No asistió', 'Horas atendidas'],
        'numeric' => [1, 2, 3, 4, 5],
        'rows' => array_map(fn ($r) => [$r['name'], $r['count'], $r['completed'], $r['cancelled'], $r['no_show'], number_format($r['hours'], 1)], $data['by_professional']),
        'empty' => 'No hay citas en el período.',
    ])

    <div class="grid gap-4 lg:grid-cols-2">
        @include('reports.partials.table', [
            'title' => 'Uso de consultorios',
            'headers' => ['Consultorio', 'Citas', 'Atendidas', 'Horas programadas'],
            'numeric' => [1, 2, 3],
            'rows' => array_map(fn ($r) => [$r['name'], $r['count'], $r['completed'], number_format($r['hours'], 1)], $data['by_room']),
            'empty' => 'No hay citas con consultorio en el período.',
        ])
        <section class="card p-5" aria-labelledby="ciclo-title">
            <h2 id="ciclo-title" class="mb-3 text-sm font-semibold uppercase tracking-wide text-mute">Ciclo de la cita</h2>
            <dl class="space-y-2 text-sm">
                <div class="flex justify-between gap-2"><dt class="text-mute">Llegada vs. hora citada (promedio)</dt><dd class="tabular-nums text-ink">{{ $min($lc['punctuality']['avg']) }}</dd></div>
                <div class="flex justify-between gap-2"><dt class="text-mute">Llegada vs. hora citada (mediana)</dt><dd class="tabular-nums text-ink">{{ $min($lc['punctuality']['median']) }}</dd></div>
                <div class="flex justify-between gap-2"><dt class="text-mute">Puntuales (± 5 min)</dt><dd class="tabular-nums text-ink">{{ $lc['punctuality']['on_time_pct'] === null ? '—' : number_format($lc['punctuality']['on_time_pct'], 1).' %' }}</dd></div>
                <div class="flex justify-between gap-2"><dt class="text-mute">Duración real vs. programada (promedio)</dt><dd class="tabular-nums text-ink">{{ $min($lc['duration']['avg_delta']) }}</dd></div>
                <div class="flex justify-between gap-2"><dt class="text-mute">Se alargaron / terminaron antes</dt><dd class="tabular-nums text-ink">{{ $lc['duration']['overrun'] }} / {{ $lc['duration']['under'] }}</dd></div>
            </dl>
            <p class="mt-3 text-xs text-mute">Negativo = antes de la hora. Solo citas con llegada registrada ({{ $lc['punctuality']['sample'] }}).</p>
        </section>
    </div>
</div>

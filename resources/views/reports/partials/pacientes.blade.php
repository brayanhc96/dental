{{-- Estadísticas de pacientes (módulo reports, 2026-12-04). $data = ['demographics' => ..., 'visits' => ...] --}}
@php($d = $data['demographics'])
@php($v = $data['visits'])
<div class="space-y-4" data-testid="reporte-pacientes">
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <section class="card p-5">
            <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-mute">Pacientes con visita</h2>
            <p class="text-3xl font-semibold tabular-nums text-ink">{{ $v['new_patients'] + $v['returning_patients'] }}</p>
            <p class="mt-1 text-sm text-mute">{{ $v['new_patients'] }} nuevos · {{ $v['returning_patients'] }} recurrentes</p>
        </section>
        <section class="card p-5">
            <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-mute">Visitas</h2>
            <p class="text-3xl font-semibold tabular-nums text-ink">{{ $v['total_visits'] }}</p>
            <p class="mt-1 text-sm text-mute">{{ number_format($v['visits_per_patient'], 2) }} por paciente</p>
        </section>
        <section class="card p-5">
            <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-mute">Fichas registradas</h2>
            <p class="text-3xl font-semibold tabular-nums text-ink">{{ $v['registered'] }}</p>
            <p class="mt-1 text-sm text-mute">altas en el período</p>
        </section>
        <section class="card p-5">
            <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-mute">Pacientes activos</h2>
            <p class="text-3xl font-semibold tabular-nums text-ink">{{ $d['total'] }}</p>
            <p class="mt-1 text-sm text-mute">foto de hoy, sin archivados</p>
        </section>
    </div>

    <p class="text-xs text-mute">Visitas = citas no canceladas ni «no asistió» en el período. «Nuevo» = sin visitas antes del período.</p>

    <div class="grid gap-4 lg:grid-cols-3">
        @include('reports.partials.table', [
            'title' => 'Edad',
            'headers' => ['Tramo', 'Pacientes'],
            'numeric' => [1],
            'rows' => $d['total'] === 0 ? [] : array_map(fn ($r) => [$r['band'], $r['count']], $d['age_bands']),
            'empty' => 'No hay pacientes.',
        ])
        @include('reports.partials.table', [
            'title' => 'Sexo',
            'headers' => ['Sexo', 'Pacientes'],
            'numeric' => [1],
            'rows' => array_map(fn ($r) => [$r['label'], $r['count']], $d['sexes']),
            'empty' => 'No hay pacientes.',
        ])
        @include('reports.partials.table', [
            'title' => 'Distrito',
            'headers' => ['Distrito', 'Pacientes'],
            'numeric' => [1],
            'rows' => array_map(fn ($r) => [$r['area'], $r['count']], $d['areas']),
            'empty' => 'No hay pacientes.',
        ])
    </div>
</div>

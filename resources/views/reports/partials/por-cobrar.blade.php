{{-- Saldos por cobrar (módulo reports, 2026-12-04). $data = BillingReport::receivables() --}}
@php($money = fn ($v) => \App\Support\MoneyFormatter::format($v))
<div class="space-y-4" data-testid="reporte-por-cobrar">
    <p class="text-sm text-mute">Foto de hoy: saldo de presupuestos aprobados (total menos lo pagado), por días desde la aprobación. No depende de las fechas del filtro.</p>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
        <section class="card p-5 lg:col-span-1">
            <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-mute">Total por cobrar</h2>
            <p class="text-3xl font-semibold tabular-nums text-ink">{{ $money($data['total']) }}</p>
            <p class="mt-1 text-sm text-mute">{{ $data['count'] }} presupuestos · {{ $data['patient_count'] }} pacientes</p>
        </section>
        @foreach ($data['buckets'] as $bucket)
            <section class="card p-5">
                <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-mute">{{ $bucket['label'] }} días</h2>
                <p class="text-2xl font-semibold tabular-nums text-ink">{{ $money($bucket['total']) }}</p>
                <p class="mt-1 text-sm text-mute">{{ $bucket['count'] }} presup. · {{ $bucket['patient_count'] }} pac.</p>
            </section>
        @endforeach
    </div>

    <section class="card overflow-x-auto" aria-label="Detalle de saldos">
        <h2 class="px-5 pt-5 text-sm font-semibold uppercase tracking-wide text-mute">Detalle (más antiguos primero)</h2>
        @if (empty($data['rows']))
            <p class="px-5 pb-5 pt-3 text-sm text-mute">No hay saldos pendientes.</p>
        @else
            <table class="mt-3 w-full min-w-[640px] text-left text-sm">
                <caption class="sr-only">Saldos pendientes por presupuesto</caption>
                <thead class="border-b border-line text-xs uppercase tracking-wide text-mute">
                    <tr>
                        <th scope="col" class="px-4 py-2 font-medium">Presupuesto</th>
                        <th scope="col" class="px-4 py-2 font-medium">Paciente</th>
                        <th scope="col" class="px-4 py-2 font-medium">Aprobado</th>
                        <th scope="col" class="px-4 py-2 text-right font-medium">Días</th>
                        <th scope="col" class="px-4 py-2 text-right font-medium">Saldo</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($data['rows'] as $row)
                        <tr class="border-b border-line last:border-0">
                            <td class="px-4 py-2 text-ink">{{ $row['number'] }}</td>
                            <td class="px-4 py-2">
                                @can('patients.view')
                                    <a href="{{ route('patients.show', $row['patient_id']) }}" class="text-accent hover:underline">{{ $row['patient'] }}</a>
                                @else
                                    <span class="text-ink">{{ $row['patient'] }}</span>
                                @endcan
                            </td>
                            <td class="px-4 py-2 text-ink">{{ $row['accepted_on'] ? \Illuminate\Support\Carbon::parse($row['accepted_on'])->format('d/m/Y') : '—' }}</td>
                            <td class="px-4 py-2 text-right tabular-nums text-ink">{{ $row['days'] }}</td>
                            <td class="px-4 py-2 text-right tabular-nums text-ink">{{ $money($row['balance']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
</div>

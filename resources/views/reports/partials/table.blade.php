{{-- Tabla simple de reporte: $title, $headers, $rows (lista de celdas ya formateadas), $numeric (índices alineados a la derecha), $empty --}}
@php($numeric = $numeric ?? [])
<section class="card overflow-x-auto" aria-label="{{ $title }}">
    <h2 class="px-5 pt-5 text-sm font-semibold uppercase tracking-wide text-mute">{{ $title }}</h2>
    @if (empty($rows))
        <p class="px-5 pb-5 pt-3 text-sm text-mute">{{ $empty ?? 'Sin datos en el período.' }}</p>
    @else
        <table class="mt-3 w-full text-left text-sm">
            <caption class="sr-only">{{ $title }}</caption>
            <thead class="border-b border-line text-xs uppercase tracking-wide text-mute">
                <tr>
                    @foreach ($headers as $i => $header)
                        <th scope="col" class="px-4 py-2 font-medium {{ in_array($i, $numeric, true) ? 'text-right' : '' }}">{{ $header }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr class="border-b border-line last:border-0">
                        @foreach ($row as $i => $cell)
                            <td class="px-4 py-2 {{ in_array($i, $numeric, true) ? 'text-right tabular-nums' : '' }} text-ink">{{ $cell }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</section>

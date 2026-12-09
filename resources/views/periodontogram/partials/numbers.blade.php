{{-- Fila con los números FDI de la arcada. Clic en el número = alternar pieza ausente/presente (solo en borrador). --}}
<tr>
    <th scope="col" class="px-2 py-1 text-left text-[11px] font-medium text-mute">Pieza</th>
    @foreach ($order as $n)
        @php $tooth = $teeth[$n] ?? null; $present = $tooth?->is_present ?? true; @endphp
        <th scope="col" colspan="3" class="border-l border-line px-0 py-1" wire:key="num-{{ $n }}-{{ $current->id }}">
            @if ($readonly)
                <span @class(['text-sm font-bold', 'text-ink' => $present, 'text-mute line-through' => ! $present]) title="{{ $present ? 'Pieza '.$n : 'Pieza '.$n.' ausente' }}">{{ $n }}</span>
            @else
                <button type="button" wire:click="toggleTooth({{ $n }}, 'is_present')"
                        aria-pressed="{{ $present ? 'false' : 'true' }}" aria-label="Pieza {{ $n }}: {{ $present ? 'presente' : 'ausente' }}. Clic para marcarla {{ $present ? 'ausente' : 'presente' }}"
                        title="{{ $present ? 'Clic para marcar ausente' : 'Ausente: clic para marcar presente' }}"
                        @class(['w-full rounded text-sm font-bold hover:bg-accent-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent', 'text-ink' => $present, 'text-mute line-through' => ! $present])>{{ $n }}</button>
            @endif
        </th>
    @endforeach
</tr>

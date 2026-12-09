{{-- Métricas por pieza: implante, movilidad, pronóstico, furcas y anchura de encía queratinizada. --}}
@foreach ($rows as [$field, $label])
    <tr class="border-b border-line">
        <th scope="row" class="whitespace-nowrap px-2 py-0.5 text-left font-medium text-ink-2">{{ $label }}</th>
        @foreach ($order as $n)
            @php
                $tooth = $teeth[$n] ?? null;
                $present = $tooth?->is_present ?? true;
                $value = $tooth?->{$field};
                $ro = $readonly || ($field !== 'is_implant' && ! $present);
            @endphp
            <td colspan="3" wire:key="t-{{ $n }}-{{ $field }}-{{ $current->id }}" @class(['h-7 border-l border-line p-0', 'opacity-40' => ! $present])>
                @if ($field === 'keratinized_gingiva_mm')
                    @if ($ro)
                        <span class="flex h-7 items-center justify-center text-ink">{{ $value ?? '' }}</span>
                    @else
                        <input type="number" inputmode="numeric" min="0" max="20" value="{{ $value }}"
                               aria-label="{{ $n }} anchura de encía queratinizada (0–20 mm)" title="Anchura de encía queratinizada (0–20 mm)"
                               x-on:focus="$el.select()" wire:change="saveGingiva({{ $n }}, $event.target.value)"
                               class="h-7 w-full appearance-none border-0 bg-card p-0 text-center text-xs text-ink focus:outline-none focus:ring-2 focus:ring-inset focus:ring-accent [-moz-appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none">
                    @endif
                @else
                    @php
                        [$text, $title] = match ($field) {
                            'is_implant' => [$value ? 'Imp' : '·', $value ? 'Implante (clic para quitar)' : 'Clic para marcar como implante'],
                            'mobility' => [$value ?? '·', 'Movilidad 0–3 (clic para cambiar)'],
                            'prognosis' => [$value?->glyph() ?? '·', 'Pronóstico: '.($value?->label() ?? 'sin dato').' (Bueno / Medio / Dudoso / Sin esperanza)'],
                            'furcation_buccal' => [$value?->value ?? '·', 'Furca vestibular (0 / I / II / III)'],
                            'furcation_lingual' => [$value?->value ?? '·', 'Furca lingual/palatina (0 / I / II / III)'],
                        };
                        $action = $field === 'is_implant' ? "toggleTooth({$n}, 'is_implant')" : "cycleTooth({$n}, '{$field}')";
                        $strong = $field === 'is_implant' ? (bool) $value : $value !== null;
                    @endphp
                    <button type="button" @disabled($ro) @if (! $ro) wire:click="{{ $action }}" @endif
                            aria-label="{{ $n }} {{ strtolower($label) }}: {{ $text === '·' ? 'sin dato' : $text }}" title="{{ $title }}"
                            @class(['flex h-7 w-full items-center justify-center text-xs enabled:hover:bg-accent-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-accent', 'font-bold text-ink' => $strong, 'text-mute' => ! $strong])>{{ $text }}</button>
                @endif
            </td>
        @endforeach
    </tr>
@endforeach

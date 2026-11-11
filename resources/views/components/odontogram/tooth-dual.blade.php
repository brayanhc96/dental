@props([
    'number' => null,
    'arch' => 'upper',
    'faces' => [],
    'symbols' => [],
    'selectedFaces' => [],
    'selected' => false,
    'candidate' => false,
    'interactive' => false,
    'toothAction' => false,
    'size' => 44,
    'uid' => 'pieza',
])

@php
    $n = (int) ($number ?? 0);
    $geo = \App\Support\OdontogramCanvas::geometry($n > 0 ? $n : 16);
    $lower = $arch === 'lower';
    $clip = 'odo-clip-dual-'.$uid.'-'.$n;
    $oclusalH = (int) round($size * 0.42);
    $lateralH = (int) round($size * 72 / 40);
    $clickable = $interactive && $n > 0;
    $label = $n > 0 ? 'Pieza '.$n : 'Pieza';
@endphp

<div
    class="odo-tooth-dual flex flex-col items-center gap-0.5"
    data-testid="odo-tooth-dual-{{ $n }}"
    aria-label="{{ $label }}"
>
    {{-- Vista oclusal (columna superior) --}}
    <svg
        viewBox="8 22 24 36"
        width="{{ $size }}"
        height="{{ $oclusalH }}"
        class="odo-tooth odo-tooth-occlusal block"
        role="group"
        aria-hidden="true"
    >
        <defs>
            <clipPath id="{{ $clip }}-o">
                <path d="{{ $geo['outline'] }}" />
            </clipPath>
        </defs>
        <g clip-path="url(#{{ $clip }}-o)">
            @foreach ($geo['faces'] as $face => $d)
                @php
                    $state = $faces[$face] ?? null;
                    $picked = in_array($face, $selectedFaces, true);
                @endphp
                <path
                    d="{{ $d }}"
                    class="odo-face"
                    data-face="{{ $face }}"
                    data-state="{{ $state['condition'] ?? '' }}"
                    data-style="{{ $state['style'] ?? '' }}"
                    data-selected="{{ $picked ? 'true' : 'false' }}"
                    @if ($clickable)
                        role="button"
                        tabindex="{{ $selected ? 0 : -1 }}"
                        wire:click="pickFace({{ $n }}, '{{ $face }}')"
                        x-on:keydown.enter.prevent="$wire.pickFace({{ $n }}, '{{ $face }}')"
                        x-on:keydown.space.prevent="$wire.pickFace({{ $n }}, '{{ $face }}')"
                    @endif
                />
            @endforeach
        </g>
    </svg>

    {{-- Vista lateral (columna inferior): raíces, corona y cara vestibular --}}
    <svg
        viewBox="0 0 40 72"
        width="{{ $size }}"
        height="{{ $lateralH }}"
        role="group"
        @class([
            'odo-tooth odo-tooth-lateral block',
            'is-selected' => $selected,
            'is-candidate' => $candidate,
        ])
    >
        <g @if ($lower) transform="translate(0 72) scale(1 -1)" @endif>
            <g
                @if ($toothAction && $n > 0)
                    role="button"
                    tabindex="-1"
                    wire:click="pickTooth({{ $n }})"
                @endif
            >
                @foreach ($geo['roots'] as $root)
                    <path d="{{ $root }}" class="odo-root" />
                @endforeach
                <path d="{{ $geo['outline'] }}" class="odo-crown" />
            </g>
            @php
                $vestibular = $geo['faces']['V'] ?? null;
                $vState = $faces['V'] ?? null;
            @endphp
            @if ($vestibular)
                <path d="{{ $vestibular }}" class="odo-face" data-face="V" data-state="{{ $vState['condition'] ?? '' }}" />
            @endif
            <path d="{{ $geo['outline'] }}" class="odo-outline" />
        </g>
    </svg>
</div>

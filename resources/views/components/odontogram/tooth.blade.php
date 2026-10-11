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
    $clip = 'odo-clip-'.$uid.'-'.$n;
    $height = (int) round($size * 72 / 40);
    $box = $geo['box'];
    $inner = $geo['inner'];
    $x0 = $box['x'];
    $y0 = $box['y'];
    $w = $box['w'];
    $h = $box['h'];
    $x1 = round($x0 + $w, 2);
    $y1 = round($y0 + $h, 2);
    $ix = $inner['x'];
    $iy = $inner['y'];
    $iw = $inner['w'];
    $ih = $inner['h'];
    $label = $n > 0 ? 'Pieza '.$n : 'Pieza';
    $clickable = $interactive && $n > 0;
@endphp

<svg
    viewBox="0 0 40 72"
    width="{{ $size }}"
    height="{{ $height }}"
    role="group"
    aria-label="{{ $label }}"
    @class([
        'odo-tooth block',
        'odo-deciduous' => $geo['deciduous'],
        'is-selected' => $selected,
        'is-candidate' => $candidate,
    ])
>
    <defs>
        <clipPath id="{{ $clip }}">
            <path d="{{ $geo['outline'] }}" />
        </clipPath>
    </defs>

    <g @if ($lower) transform="translate(0 72) scale(1 -1)" @endif>
        <g
            @if ($toothAction && $n > 0)
                role="button"
                tabindex="-1"
                aria-label="{{ $label }}"
                wire:click="pickTooth({{ $n }})"
            @endif
        >
            @foreach ($geo['roots'] as $root)
                <path d="{{ $root }}" class="odo-root" />
            @endforeach
            <path d="{{ $geo['outline'] }}" class="odo-crown" />
        </g>

        <g clip-path="url(#{{ $clip }})">
            @foreach ($geo['faces'] as $face => $d)
                @php
                    $state = $faces[$face] ?? null;
                    $picked = in_array($face, $selectedFaces, true);
                    $faceName = \App\Support\OdontogramCanvas::faceName($face, $n);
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
                        aria-label="{{ $label }}, cara {{ $faceName }}"
                        aria-pressed="{{ $picked ? 'true' : 'false' }}"
                        wire:click="pickFace({{ $n }}, '{{ $face }}')"
                        x-on:keydown.enter.prevent="$wire.pickFace({{ $n }}, '{{ $face }}')"
                        x-on:keydown.space.prevent="$wire.pickFace({{ $n }}, '{{ $face }}')"
                    @endif
                >
                    <title>{{ $label }} · {{ $faceName }} ({{ $face }})</title>
                </path>
            @endforeach
        </g>

        <path d="{{ $geo['outline'] }}" class="odo-outline" />

        @if (($faces['O']['style'] ?? null) === 'fissure')
            <path d="{{ $geo['fissure'] }}" class="odo-glyph odo-ink-{{ $faces['O']['condition'] }}" />
        @endif

        @foreach ($symbols as $symbol)
            @php
                $ink = 'odo-glyph odo-ink-'.$symbol['condition'];
                $fill = 'odo-fill-'.$symbol['condition'];
            @endphp
            @switch($symbol['kind'])
                @case('cross')
                    <path class="{{ $ink }}" d="M{{ $x0 }} {{ $y0 }} L{{ $x1 }} {{ $y1 }} M{{ $x1 }} {{ $y0 }} L{{ $x0 }} {{ $y1 }}" />
                    @break
                @case('frame')
                    <rect class="{{ $ink }}" x="{{ round($x0 - 3, 2) }}" y="{{ round($y0 - 3, 2) }}" width="{{ round($w + 6, 2) }}" height="{{ round($h + 6, 2) }}" rx="6" />
                    @break
                @case('post')
                    <path class="{{ $ink }}" d="M20 6 V{{ round($y0 + 2, 2) }}" />
                    <rect class="{{ $ink }}" x="16" y="{{ round($iy + $ih / 2 - 4, 2) }}" width="8" height="8" rx="1" />
                    @break
                @case('root')
                    @foreach ($geo['rootColumns'] as [$rx, $apex])
                        <path class="{{ $ink }}" d="M{{ $rx }} {{ round($apex + 3, 2) }} V{{ round($y0 + 2, 2) }}" />
                    @endforeach
                    @break
                @case('pulp')
                    <rect class="{{ $fill }}" x="{{ round($ix + 1.5, 2) }}" y="{{ round($iy + 1.5, 2) }}" width="{{ round($iw - 3, 2) }}" height="{{ round($ih - 3, 2) }}" rx="3" opacity=".85" />
                    @break
                @case('zone')
                    <rect class="{{ $fill }}" x="{{ round($x0 + 2, 2) }}" y="{{ round($y1 - 8, 2) }}" width="{{ round($w - 4, 2) }}" height="5" rx="2" opacity=".9" />
                    @break
                @case('fracture')
                    <path class="{{ $ink }}" d="M{{ round($x0 - 1, 2) }} {{ round($y0 + 16, 2) }} L{{ round($x1 + 1, 2) }} {{ round($y0 + 26, 2) }}" />
                    @break
                @case('curve')
                    @if (($symbol['direction'] ?? 'H') === 'A')
                        <path class="{{ $ink }}" d="M{{ round($x1 + 3, 2) }} {{ round($y0 + 4, 2) }} Q{{ round($x1 + 7, 2) }} {{ round($y0 + 14, 2) }} {{ round($x1 - 1, 2) }} {{ round($y0 + 20, 2) }} M{{ round($x1 - 1, 2) }} {{ round($y0 + 20, 2) }} L{{ round($x1 - 4, 2) }} {{ round($y0 + 16, 2) }} M{{ round($x1 - 1, 2) }} {{ round($y0 + 20, 2) }} L{{ round($x1 - 5, 2) }} {{ round($y0 + 21, 2) }}" />
                    @else
                        <path class="{{ $ink }}" d="M{{ round($x0 - 3, 2) }} {{ round($y0 + 4, 2) }} Q{{ round($x0 - 7, 2) }} {{ round($y0 + 14, 2) }} {{ round($x0 + 1, 2) }} {{ round($y0 + 20, 2) }} M{{ round($x0 + 1, 2) }} {{ round($y0 + 20, 2) }} L{{ round($x0 + 4, 2) }} {{ round($y0 + 16, 2) }} M{{ round($x0 + 1, 2) }} {{ round($y0 + 20, 2) }} L{{ round($x0 + 5, 2) }} {{ round($y0 + 21, 2) }}" />
                    @endif
                    @break
                @case('triangle')
                    <path class="{{ $ink }}" d="M{{ round($x1 + 2, 2) }} {{ round($y0 + 9, 2) }} L{{ round($x1 + 8, 2) }} {{ round($y0 + 9, 2) }} L{{ round($x1 + 5, 2) }} {{ round($y0 + 3, 2) }} Z" />
                    @break
                @case('wave')
                    <path class="{{ $ink }}" d="M20 2 L16 6 L24 10 L16 14 L20 18 M17 15 L20 18 L23 15" />
                    @break
                @case('extrude')
                    <path class="{{ $ink }}" d="M20 {{ round($y1 + 2, 2) }} V{{ round($y1 + 9, 2) }} M16 {{ round($y1 + 6, 2) }} L20 {{ round($y1 + 9, 2) }} L24 {{ round($y1 + 6, 2) }}" />
                    @break
                @case('intrude')
                    <path class="{{ $ink }}" d="M20 {{ round($y1 + 9, 2) }} V{{ round($y1 + 2, 2) }} M16 {{ round($y1 + 5, 2) }} L20 {{ round($y1 + 2, 2) }} L24 {{ round($y1 + 5, 2) }}" />
                    @break
            @endswitch
        @endforeach
    </g>
</svg>

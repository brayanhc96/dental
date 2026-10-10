@props([
    'kind',
    'condition' => 'bad',
    'x' => 0,
    'x1' => 0,
    'x2' => 0,
    'y' => 0,
])

{{-- Coordenadas en px dentro de la fila del odontograma (ver OdontogramCanvas::rows). --}}
@php
    $ink = 'odo-glyph odo-ink-'.$condition;
    $zigzag = 'M'.$x1.' '.$y;
    $up = true;
    for ($k = $x1 + 6; $k <= $x2; $k += 6) {
        $zigzag .= ' L'.$k.' '.($up ? $y - 3 : $y + 3);
        $up = ! $up;
    }
@endphp

@switch($kind)
    @case('diastema')
        <path class="{{ $ink }}" d="M{{ $x - 2 }} {{ $y - 9 }} Q{{ $x + 3 }} {{ $y }} {{ $x - 2 }} {{ $y + 9 }} M{{ $x + 2 }} {{ $y - 9 }} Q{{ $x - 3 }} {{ $y }} {{ $x + 2 }} {{ $y + 9 }}" />
        @break
    @case('fusion')
        {{-- Dos figuras que se cruzan, una por número: 48px entre piezas obliga a aplanarlas (rx 26, ry 11). --}}
        <ellipse class="{{ $ink }}" cx="{{ $x1 }}" cy="{{ $y }}" rx="26" ry="11" />
        <ellipse class="{{ $ink }}" cx="{{ $x2 }}" cy="{{ $y }}" rx="26" ry="11" />
        @break
    @case('supernumerary')
        <circle cx="{{ $x }}" cy="{{ $y }}" r="7" class="{{ $ink }}" style="fill: var(--odo-paper)" />
        <text x="{{ $x }}" y="{{ $y + 3 }}" text-anchor="middle" class="odo-ink-{{ $condition }}" style="font-size: 9px; font-weight: 700; fill: currentColor">S</text>
        @break
    @case('transposition')
        <path class="{{ $ink }}" d="M{{ $x - 7 }} {{ $y - 5 }} C{{ $x - 2 }} {{ $y - 5 }} {{ $x + 2 }} {{ $y + 5 }} {{ $x + 7 }} {{ $y + 5 }} M{{ $x - 7 }} {{ $y + 5 }} C{{ $x - 2 }} {{ $y + 5 }} {{ $x + 2 }} {{ $y - 5 }} {{ $x + 7 }} {{ $y - 5 }}" />
        @break
    @case('ortho')
        <path class="{{ $ink }}" d="M{{ $x1 }} {{ $y }} H{{ $x2 }}" />
        @foreach ([$x1, $x2] as $end)
            <rect class="{{ $ink }}" style="fill: var(--odo-paper)" x="{{ $end - 4 }}" y="{{ $y - 4 }}" width="8" height="8" />
            <path class="{{ $ink }}" d="M{{ $end - 2.5 }} {{ $y - 2.5 }} L{{ $end + 2.5 }} {{ $y + 2.5 }} M{{ $end + 2.5 }} {{ $y - 2.5 }} L{{ $end - 2.5 }} {{ $y + 2.5 }}" />
        @endforeach
        @break
    @case('bridge')
        <path class="{{ $ink }}" d="M{{ $x1 }} {{ $y }} H{{ $x2 }} M{{ $x1 }} {{ $y - 6 }} V{{ $y + 6 }} M{{ $x2 }} {{ $y - 6 }} V{{ $y + 6 }}" />
        @break
    @case('removable')
    @case('denture')
        <path class="{{ $ink }}" d="M{{ $x1 }} {{ $y - 3 }} H{{ $x2 }} M{{ $x1 }} {{ $y + 3 }} H{{ $x2 }}" />
        @break
    @case('zigzag')
        <path class="{{ $ink }}" d="{{ $zigzag }}" />
        @break
    @case('edentulous')
        <path class="{{ $ink }}" d="M{{ $x1 }} {{ $y }} H{{ $x2 }}" />
        @break
@endswitch

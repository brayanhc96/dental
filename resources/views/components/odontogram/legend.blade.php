{{-- Leyenda bajo el gráfico: colores oficiales NTS 188 y figuras de pieza y de tramo. Las muestras van en tinta neutra. --}}
@props([
    'embedded' => false,
])

@php
    $toothSamples = [
        ['kind' => 'cross', 'label' => 'Pieza ausente (aspa, siempre azul)'],
        ['kind' => 'frame', 'label' => 'Corona (CT: roja)'],
        ['kind' => 'root', 'label' => 'Conductos (TC, PC)'],
        ['kind' => 'fracture', 'label' => 'Fractura (siempre roja)'],
    ];
    $spanSamples = [
        ['kind' => 'diastema', 'label' => 'Diastema'],
        ['kind' => 'bridge', 'label' => 'Prótesis fija (puente)'],
        ['kind' => 'removable', 'label' => 'Prótesis removible'],
        ['kind' => 'edentulous', 'label' => 'Edéntulo total'],
    ];
@endphp

<div
    @class([
        'border-t border-line pt-4' => ! $embedded,
        'pt-2' => $embedded,
        'mt-5' => ! $embedded,
    ])
    role="group"
    aria-label="Leyenda del odontograma"
>
    <ul class="flex flex-wrap gap-x-5 gap-y-2 text-xs font-medium text-ink-2" role="list">
        <li class="inline-flex items-center gap-2"><span class="size-3 rounded-sm bg-odonto-blue" aria-hidden="true"></span>Azul: bueno o realizado</li>
        <li class="inline-flex items-center gap-2"><span class="size-3 rounded-sm bg-odonto-red" aria-hidden="true"></span>Rojo: malo o pendiente</li>
        <li class="inline-flex items-center gap-2"><span class="size-3 rounded-sm border-2 border-ink-2" aria-hidden="true"></span>Contorno: restauración temporal · Líneas en la oclusal: sellante</li>
    </ul>

    <ul class="mt-3 grid grid-cols-2 gap-x-4 gap-y-3 text-xs text-ink-2 sm:grid-cols-4" role="list">
        @foreach ($toothSamples as $sample)
            <li class="flex items-center gap-2">
                <span class="shrink-0" aria-hidden="true">
                    <x-odontogram.tooth :number="16" :symbols="[['kind' => $sample['kind'], 'condition' => 'neutral']]" :size="22" :uid="'leyenda-'.$sample['kind']" />
                </span>
                {{ $sample['label'] }}
            </li>
        @endforeach

        @foreach ($spanSamples as $sample)
            <li class="flex items-center gap-2">
                <svg viewBox="0 0 48 22" width="48" height="22" class="shrink-0 overflow-visible" aria-hidden="true">
                    <x-odontogram.span :kind="$sample['kind']" condition="neutral" :x="24" :x1="4" :x2="44" :y="11" />
                </svg>
                {{ $sample['label'] }}
            </li>
        @endforeach
    </ul>

    <p class="mt-3 text-[11px] text-mute">Las figuras de esta leyenda van en negro; en el gráfico toman azul o rojo según el estado registrado. Extracción indicada: convención de la clínica (sigla EX), sin figura NTS en la pieza.</p>
</div>

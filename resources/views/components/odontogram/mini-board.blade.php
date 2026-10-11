@props([
    'rows' => [],
    'paint' => [],
    'uid' => 'compare',
])

<div {{ $attributes->class(['odo-compare-board odo-board rounded-lg border border-line bg-card p-2']) }} data-testid="odo-compare-canvas">
    <div class="odo-scroll overflow-x-auto pb-1">
        <div class="odo-compare-scale mx-auto w-max">
            @foreach ($rows as $index => $row)
                @if ($index > 0 && $rows[$index - 1]['arch'] !== $row['arch'])
                    <div class="odo-plane my-2" aria-hidden="true"></div>
                @endif

                <p class="odo-caption mb-0.5 mt-2 text-left">{{ $row['label'] }}</p>

                <div class="relative flex" style="width: {{ $row['width'] }}px; height: {{ \App\Support\OdontogramCanvas::ROW }}px">
                    @foreach ($row['cells'] as $cell)
                        @if ($cell['index'] === $row['half'])
                            <div class="odo-midline" style="width: {{ \App\Support\OdontogramCanvas::MIDLINE }}px" aria-hidden="true"></div>
                        @endif

                        @php
                            $info = $paint[$cell['number']] ?? null;
                            $siglas = $info['siglas'] ?? [];
                            $ring = $info['ring'] ?? null;
                        @endphp

                        <div
                            class="odo-cell {{ $row['arch'] === 'lower' ? 'flex-col-reverse' : 'flex-col' }}"
                            style="width: {{ \App\Support\OdontogramCanvas::CELL }}px"
                        >
                            <span class="odo-box{{ $siglas !== [] ? ' has-siglas' : '' }}" aria-hidden="true">
                                @foreach ($siglas as $sigla)
                                    <span class="odo-sigla-{{ $sigla['condition'] }}">{{ $sigla['text'] }}</span>
                                @endforeach
                            </span>

                            <span
                                @class([
                                    'odo-num',
                                    'is-ring-good' => $ring === 'good',
                                    'is-ring-bad' => $ring === 'bad',
                                ])
                                aria-hidden="true"
                            >{{ $cell['number'] }}</span>

                            <x-odontogram.tooth
                                :number="$cell['number']"
                                :arch="$row['arch']"
                                :faces="$info['faces'] ?? []"
                                :symbols="$info['symbols'] ?? []"
                                :selected="false"
                                :selected-faces="[]"
                                :candidate="false"
                                :interactive="false"
                                :tooth-action="false"
                                :uid="$uid.'-'.$cell['number']"
                            />
                        </div>
                    @endforeach

                    <svg
                        class="pointer-events-none absolute left-0 top-0 overflow-visible"
                        width="{{ $row['width'] }}"
                        height="{{ \App\Support\OdontogramCanvas::ROW }}"
                        viewBox="0 0 {{ $row['width'] }} {{ \App\Support\OdontogramCanvas::ROW }}"
                        aria-hidden="true"
                    >
                        @foreach ($row['overlays'] as $overlay)
                            <x-odontogram.span
                                :kind="$overlay['kind']"
                                :condition="$overlay['condition']"
                                :x="$overlay['x']"
                                :x1="$overlay['x1']"
                                :x2="$overlay['x2']"
                                :y="$overlay['y']"
                            />
                        @endforeach
                    </svg>
                </div>
            @endforeach
        </div>
    </div>
</div>

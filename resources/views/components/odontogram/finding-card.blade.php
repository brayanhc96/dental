@props(['item', 'selected' => false])

{{-- Tarjeta de hallazgo del selector. El popover aparece al pasar el cursor o enfocar la tarjeta. --}}
<div class="group relative">
    <button
        type="button"
        wire:click="pickFinding('{{ $item->code }}')"
        aria-pressed="{{ $selected ? 'true' : 'false' }}"
        aria-describedby="odo-tip-{{ $item->code }}"
        @class([
            'flex h-full w-full flex-col gap-1 rounded-lg border px-3 py-2 text-left transition hover:border-accent hover:bg-accent-50 focus-visible:ring-2 focus-visible:ring-accent',
            'border-accent bg-accent-50 ring-1 ring-accent' => $selected,
            'border-line bg-card' => ! $selected,
        ])
    >
        <span class="text-sm font-semibold leading-snug text-ink">{{ $item->name }}</span>
        <span class="text-[11px] text-mute">{{ $item->numeral ? 'NTS 188 · '.$item->numeral : 'Convención de la clínica' }}</span>
        @if (count($item->abbreviations ?? []) > 0)
            <span class="mt-0.5 flex flex-wrap gap-1">
                @foreach ($item->abbreviations as $sigla)
                    <span class="rounded border border-line px-1.5 text-[10px] font-bold text-ink-2">{{ $sigla }}</span>
                @endforeach
            </span>
        @endif
    </button>

    <div
        id="odo-tip-{{ $item->code }}"
        role="tooltip"
        class="pointer-events-none absolute left-0 top-full z-30 mt-1 hidden w-64 rounded-lg border border-line bg-card p-3 text-xs text-ink-2 shadow-lg group-hover:block group-focus-within:block"
    >
        <p class="font-semibold text-ink">{{ $item->name }}</p>
        @if ($item->location)
            <p class="mt-1">Ubicación: {{ $item->location }}</p>
        @endif
        @if ($item->notes)
            <p class="mt-1">{{ $item->notes }}</p>
        @endif
    </div>
</div>

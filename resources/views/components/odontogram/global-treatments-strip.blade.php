@props(['findings' => collect(), 'readOnly' => false])

@if ($findings->isNotEmpty())
    <section
        class="flex flex-wrap items-center gap-2 rounded-xl border border-line bg-card px-3 py-2"
        data-testid="odo-global-strip"
        aria-label="Hallazgos de arcada"
    >
        <span class="text-[11px] font-semibold uppercase tracking-wider text-mute">Arcada</span>
        @foreach ($findings as $finding)
            <button
                type="button"
                wire:click="openEdit({{ $finding->id }})"
                @class([
                    'rounded-full border px-2.5 py-1 text-xs font-semibold transition hover:border-accent',
                    'border-[var(--odonto-blue)] text-[var(--odonto-blue)]' => $finding->condition->value === 'good',
                    'border-[var(--odonto-red)] text-[var(--odonto-red)]' => $finding->condition->value === 'bad',
                ])
                wire:key="global-{{ $finding->id }}"
            >
                {{ $finding->catalog?->name ?? $finding->finding_code }}
                <span class="text-mute">· {{ $finding->arch === 'upper' ? 'Sup.' : 'Inf.' }}</span>
            </button>
        @endforeach
    </section>
@endif

@props([
    'specialties' => [],
    'specialty' => 'todos',
    'brush' => false,
    'readOnly' => false,
    'canUndo' => false,
])

@if (! $readOnly)
    <div
        class="rounded-xl border border-line bg-card p-3 shadow-sm"
        data-testid="odo-treatment-bar"
        role="region"
        aria-label="Barra de hallazgos MINSA"
    >
        <div class="flex flex-col gap-3 lg:flex-row lg:items-center">
            <div class="flex min-w-0 flex-1 items-center gap-2">
                <label for="odo-catalog-search" class="sr-only">Buscar hallazgo en el catálogo MINSA</label>
                <input
                    id="odo-catalog-search"
                    type="search"
                    x-data
                    x-on:input="$dispatch('catalog-search-sync', { search: $event.target.value })"
                    class="field h-9 min-w-0 flex-1 py-0 text-sm"
                    placeholder="Buscar hallazgo ( / )"
                />
                <button
                    type="button"
                    wire:click="toggleBrush"
                    aria-pressed="{{ $brush ? 'true' : 'false' }}"
                    title="Pincel (tecla B)"
                    @class([
                        'btn-outline h-9 shrink-0 text-sm',
                        'bg-accent-50 ring-2 ring-accent' => $brush,
                    ])
                >Pincel</button>
                <button
                    type="button"
                    wire:click="undoLast"
                    data-testid="odo-undo"
                    title="Deshacer último hallazgo"
                    @disabled(! $canUndo)
                    class="btn-outline h-9 shrink-0 text-sm disabled:opacity-40"
                >Deshacer</button>
            </div>

            <div class="flex flex-wrap gap-1.5 overflow-x-auto pb-0.5" role="tablist" aria-label="Especialidades del catálogo">
                @foreach ($specialties as $key => $label)
                    <button
                        type="button"
                        role="tab"
                        wire:click="setSpecialty('{{ $key }}')"
                        aria-selected="{{ $specialty === $key ? 'true' : 'false' }}"
                        @class([
                            'h-8 shrink-0 whitespace-nowrap rounded-full px-3 text-xs font-semibold',
                            'bg-primary text-white' => $specialty === $key,
                            'border border-line text-ink-2 hover:bg-accent-50' => $specialty !== $key,
                        ])
                    >{{ $label }}</button>
                @endforeach
            </div>
        </div>
    </div>
@endif

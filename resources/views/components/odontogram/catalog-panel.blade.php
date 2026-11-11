@props([
    'items' => [],
    'recent' => [],
    'specialties' => [],
    'specialty' => 'todos',
    'catalogSearch' => '',
    'findingCode' => null,
    'brush' => false,
    'brushable' => false,
    'selectedFinding' => null,
])

<div
    class="mt-3 space-y-3"
    data-testid="odo-catalog-alpine"
    x-data="{
        items: @js($items),
        recent: @js($recent),
        specialties: @js($specialties),
        specialty: @entangle('specialty'),
        search: @js($catalogSearch),
        selected: @entangle('findingCode'),
        filtered() {
            let list = this.items;
            if (this.specialty !== 'todos') {
                list = list.filter(i => i.specialty === this.specialty);
            }
            const q = this.search.trim().toLowerCase();
            if (q !== '') {
                list = list.filter(i => i.name.toLowerCase().includes(q) || i.code.toLowerCase().includes(q));
            }
            return list.slice(0, 80);
        },
        showRecent() {
            return this.recent.length > 0 && this.search.trim() === '';
        }
    }"
    x-on:catalog-search-sync.window="search = ($event.detail?.search ?? $event.detail) ?? ''"
>
    @if ($brush)
        <p class="rounded-lg bg-accent-50 px-3 py-2 text-xs text-ink-2" role="status">
            @if ($findingCode === null)
                Pincel activo: elige un hallazgo y luego toca las piezas.
            @elseif ($brushable)
                Pincel activo: toca una pieza para registrar «{{ $selectedFinding?->name }}».
            @else
                Este hallazgo necesita caras, arcada, otra pieza o siglas. El pincel no aplica.
            @endif
        </p>
    @endif

    <template x-if="showRecent()">
        <div>
            <p class="field-label">Recientes</p>
            <div class="mt-1 grid gap-2 sm:grid-cols-2">
                <template x-for="item in recent" :key="'recent-'+item.code">
                    <div class="group relative">
                        <button
                            type="button"
                            x-bind:id="'odo-tip-'+item.code"
                            x-on:click="$wire.pickFinding(item.code)"
                        x-bind:aria-pressed="selected === item.code"
                        x-bind:aria-describedby="'odo-tip-pop-'+item.code"
                        class="flex h-full w-full flex-col gap-1 rounded-lg border px-3 py-2 text-left transition hover:border-accent hover:bg-accent-50 focus-visible:ring-2 focus-visible:ring-accent"
                            x-bind:class="selected === item.code ? 'border-accent bg-accent-50 ring-1 ring-accent' : 'border-line bg-card'"
                        >
                            <span class="text-sm font-semibold leading-snug text-ink" x-text="item.name"></span>
                            <span class="text-[11px] text-mute" x-text="item.numeral ? 'NTS 188 · '+item.numeral : 'Convención de la clínica'"></span>
                        </button>
                    </div>
                </template>
            </div>
        </div>
    </template>

    <div class="max-h-96 overflow-y-auto pr-1">
        <div class="grid gap-2 sm:grid-cols-2" aria-label="Hallazgos del catálogo">
            <template x-for="item in filtered()" :key="'cat-'+item.code">
                <div class="group relative">
                    <button
                        type="button"
                        x-bind:id="'odo-tip-'+item.code"
                        x-on:click="$wire.pickFinding(item.code)"
                        x-bind:aria-pressed="selected === item.code"
                        x-bind:aria-describedby="'odo-tip-'+item.code"
                        class="flex h-full w-full flex-col gap-1 rounded-lg border px-3 py-2 text-left transition hover:border-accent hover:bg-accent-50 focus-visible:ring-2 focus-visible:ring-accent"
                        x-bind:class="selected === item.code ? 'border-accent bg-accent-50 ring-1 ring-accent' : 'border-line bg-card'"
                    >
                        <span class="text-sm font-semibold leading-snug text-ink" x-text="item.name"></span>
                        <span class="text-[11px] text-mute" x-text="item.numeral ? 'NTS 188 · '+item.numeral : 'Convención de la clínica'"></span>
                        <template x-if="item.abbreviations && item.abbreviations.length">
                            <span class="mt-0.5 flex flex-wrap gap-1">
                                <template x-for="sigla in item.abbreviations" :key="sigla">
                                    <span class="rounded border border-line px-1.5 text-[10px] font-bold text-ink-2" x-text="sigla"></span>
                                </template>
                            </span>
                        </template>
                    </button>
                    <div
                        x-bind:id="'odo-tip-pop-'+item.code"
                        role="tooltip"
                        class="pointer-events-none absolute left-0 top-full z-30 mt-1 hidden w-64 rounded-lg border border-line bg-card p-3 text-xs text-ink-2 shadow-lg group-hover:block group-focus-within:block"
                    >
                        <p class="font-semibold text-ink" x-text="item.name"></p>
                        <template x-if="item.location">
                            <p class="mt-1" x-text="'Ubicación: '+item.location"></p>
                        </template>
                        <template x-if="item.notes">
                            <p class="mt-1" x-text="item.notes"></p>
                        </template>
                    </div>
                </div>
            </template>
            <p x-show="filtered().length === 0" class="py-2 text-sm text-mute sm:col-span-2">Sin resultados. Prueba otra especialidad o borra la búsqueda.</p>
        </div>
    </div>

    <p class="text-[11px] text-mute">Atajos: / buscar · B pincel · Esc cancelar · Ctrl+Z deshacer.</p>
</div>

{{-- Avisos: Livewire → $this->dispatch('toast', message: '…', type: 'ok|danger|warn|info'); redirect → session('toast'). --}}
<div x-data="{
        items: [],
        add(d) { const id = Date.now() + Math.random(); this.items.push({ id, type: 'ok', ...d }); setTimeout(() => this.remove(id), 5000) },
        remove(id) { this.items = this.items.filter(i => i.id !== id) },
     }"
     x-on:toast.window="add($event.detail)"
     @if (session('toast')) x-init="add({ message: @js(session('toast')) })" @endif
     class="pointer-events-none fixed inset-x-0 bottom-[calc(76px+env(safe-area-inset-bottom))] z-50 flex flex-col items-center gap-2 px-4 nav:bottom-6 nav:items-end nav:px-6">
    <template x-for="t in items" :key="t.id">
        <div role="status" aria-live="polite"
             x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 translate-y-2"
             x-transition:leave="transition ease-out duration-150" x-transition:leave-end="opacity-0"
             class="pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink shadow-card">
            <i class="ph-duotone mt-0.5 text-lg" aria-hidden="true"
               :class="{ ok: 'ph-check-circle text-ok', danger: 'ph-warning-circle text-danger', warn: 'ph-warning text-warn', info: 'ph-info text-info' }[t.type]"></i>
            <p class="flex-1" x-text="t.message"></p>
            <button type="button" x-on:click="remove(t.id)" class="text-mute hover:text-ink" aria-label="Cerrar aviso">
                <i class="ph-duotone ph-x" aria-hidden="true"></i>
            </button>
        </div>
    </template>
</div>

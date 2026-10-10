{{--
    Confirmación de acciones irreversibles (spec §4.8). <dialog> nativo: foco atrapado y Esc gratis.
    <x-confirm-dialog title="¿Anular el cobro?" action="voidPayment" confirm="Anular cobro" danger reason>
        <x-slot:trigger><button class="btn-outline">Anular</button></x-slot:trigger>
        Resumen de lo que se va a hacer…
    </x-confirm-dialog>
    Con `reason`, el motivo se envía como argumento: $wire.call(action, motivo).
--}}
@props(['title', 'action', 'confirm' => 'Confirmar', 'danger' => false, 'reason' => false])

<div x-data="{ reason: '' }" class="contents">
    <span x-on:click="$refs.dialog.showModal()">{{ $trigger }}</span>

    <dialog x-ref="dialog" aria-labelledby="{{ $id = 'dlg-'.Str::random(6) }}"
            class="w-[calc(100%-2rem)] max-w-md rounded-xl border border-line bg-card p-0 text-ink shadow-card backdrop:bg-black/60">
        <form method="dialog" class="p-6" x-on:submit.prevent="$wire.call(@js($action){{ $reason ? ', reason' : '' }}); $refs.dialog.close(); reason = ''">
            <h2 id="{{ $id }}" class="text-lg font-bold">{{ $title }}</h2>
            <div class="mt-2 text-sm text-ink-2">{{ $slot }}</div>
            @if ($reason)
                <label for="{{ $id }}-reason" class="field-label mt-4">Motivo</label>
                <textarea id="{{ $id }}-reason" x-model="reason" required minlength="5" rows="2" class="field"></textarea>
            @endif
            <div class="mt-6 flex flex-col-reverse gap-2 xs:flex-row xs:justify-end">
                <button type="button" class="btn-outline" x-on:click="$refs.dialog.close()">Volver</button>
                <button type="submit" class="{{ $danger ? 'btn-danger' : 'btn-primary' }}">{{ $confirm }}</button>
            </div>
        </form>
    </dialog>
</div>

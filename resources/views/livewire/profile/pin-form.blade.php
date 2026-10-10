<?php

use App\Services\TrustedDevices;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Livewire\Volt\Component;

new class extends Component
{
    public string $pin = '';

    public string $pin_confirmation = '';

    public function savePin(): void
    {
        $validated = $this->validate([
            'pin' => ['required', 'regex:/^\d{4,6}$/', 'confirmed'],
        ], [
            'pin.regex' => 'El PIN debe tener de 4 a 6 dígitos.',
        ]);

        $user = Auth::user();
        $user->forceFill([
            'pin_hash' => Hash::make($validated['pin']),
            'pin_set_at' => now(),
        ])->save();

        app(TrustedDevices::class)->revokeForClinicOnPinChange($user);

        $this->reset('pin', 'pin_confirmation');
        $this->dispatch('pin-saved');
    }

    public function trust(TrustedDevices $devices): void
    {
        $devices->trust();
        $this->dispatch('device-trusted');
    }
}; ?>

<section>
    <header>
        <h2 class="text-lg font-bold text-ink">PIN de esta PC</h2>
        <p class="mt-1 text-sm text-mute">El PIN solo entra en una computadora habilitada después de un login completo. 4 a 6 dígitos.</p>
    </header>

    <form wire:submit="savePin" class="mt-6 space-y-4">
        <x-input name="pin" label="PIN" type="password" inputmode="numeric" wire:model="pin" autocomplete="off" />
        <x-input name="pin_confirmation" label="Confirmar PIN" type="password" inputmode="numeric" wire:model="pin_confirmation" autocomplete="off" />
        <div class="flex flex-wrap items-center gap-3">
            <button type="submit" class="btn-primary">Guardar PIN</button>
            <button type="button" wire:click="trust" class="btn-outline">Habilitar esta PC</button>
            <x-action-message on="pin-saved">PIN guardado.</x-action-message>
            <x-action-message on="device-trusted">PC habilitada.</x-action-message>
        </div>
    </form>
</section>

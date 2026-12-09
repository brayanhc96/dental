<?php

use App\Services\Agenda\PublicCheckinService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

/**
 * Llegada del paciente por QR (réplica DentalPin `/p/check-in/<token>`). Pública, sin login.
 * El GET solo muestra la página; el canje se hace por la petición POST de Livewire (wire:init).
 */
new #[Layout('layouts.guest')] class extends Component
{
    #[Locked]
    public string $token = '';

    /** loading | done | invalid | throttled */
    public string $state = 'loading';

    public function mount(string $token): void
    {
        $this->token = $token;
    }

    public function redeem(PublicCheckinService $checkin): void
    {
        if ($this->state !== 'loading') {
            return;
        }

        $result = $checkin->redeem($this->token, (string) request()->ip());

        $this->state = match ($result) {
            PublicCheckinService::DONE, PublicCheckinService::ALREADY => 'done',
            PublicCheckinService::THROTTLED => 'throttled',
            default => 'invalid',
        };
    }
}; ?>

<div wire:init="redeem" class="text-center">
    <h1 class="text-lg font-bold text-ink">Registro de llegada</h1>

    <div class="py-6" aria-live="polite">
        @if ($state === 'loading')
            <p class="text-mute">Registrando tu llegada…</p>
        @elseif ($state === 'done')
            <i class="ph-duotone ph-check-circle text-4xl text-ok" aria-hidden="true"></i>
            <p class="mt-3 text-ink">Llegada registrada. Toma asiento, te llamaremos en breve.</p>
        @elseif ($state === 'throttled')
            <p class="text-ink">Demasiados intentos. Espera un momento o acércate a recepción.</p>
        @else
            <i class="ph-duotone ph-warning-circle text-4xl text-danger" aria-hidden="true"></i>
            <p class="mt-3 text-ink">Este código no es válido o ya venció. Pide uno nuevo en recepción.</p>
        @endif
    </div>
</div>

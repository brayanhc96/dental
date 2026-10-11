<?php

use App\Models\PatientLoginChallenge;
use App\Services\PatientPortal;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.portal')] class extends Component
{
    /** identify: documento y fecha de nacimiento. verify: código de 6 dígitos. */
    public string $step = 'identify';

    public string $documentType = 'dni';

    public string $documentNumber = '';

    public string $birthDate = '';

    public string $code = '';

    public string $maskedDestination = '';

    public function mount(PatientPortal $portal): void
    {
        if ($portal->current() !== null) {
            $this->redirect(route('portal.home'), navigate: false);
        }
    }

    public function identify(PatientPortal $portal): void
    {
        $this->validate([
            'documentType' => ['required', 'in:dni,ce,passport'],
            'documentNumber' => ['required', 'string', 'max:20'],
            'birthDate' => ['required', 'date_format:Y-m-d'],
        ], [], ['documentNumber' => 'documento', 'birthDate' => 'fecha de nacimiento']);

        $limiterKey = 'portal-identify:'.request()->ip();
        if (RateLimiter::tooManyAttempts($limiterKey, 5)) {
            $this->addError('documentNumber', 'Demasiados intentos. Espere 15 minutos e inténtelo de nuevo.');

            return;
        }
        RateLimiter::hit($limiterKey, 900);

        $patient = $portal->identify($this->documentType, $this->documentNumber, $this->birthDate);
        $challenge = $patient === null ? null : $portal->issue($patient);

        if ($challenge === null) {
            // Mismo mensaje para documento inexistente, fecha errada, portal apagado o paciente bloqueado.
            $this->addError('documentNumber', PatientPortal::GENERIC_FAILURE);

            return;
        }

        session(['portal_challenge_id' => $challenge->id]);
        $this->maskedDestination = $challenge->destination_masked;
        $this->step = 'verify';
        $this->code = '';
    }

    public function verify(PatientPortal $portal): void
    {
        $this->validate(['code' => ['required', 'digits:6']], [], ['code' => 'código']);

        $limiterKey = 'portal-verify:'.request()->ip();
        if (RateLimiter::tooManyAttempts($limiterKey, 10)) {
            $this->addError('code', 'Demasiados intentos. Espere 15 minutos.');

            return;
        }
        RateLimiter::hit($limiterKey, 900);

        $challenge = PatientLoginChallenge::query()->find(session('portal_challenge_id'));

        if ($challenge === null || ! $portal->verify($challenge, $this->code)) {
            $this->addError('code', 'El código es incorrecto o venció. Pida uno nuevo en recepción.');

            return;
        }

        $portal->signIn($challenge->patient);
        session()->forget('portal_challenge_id');
        $this->redirect(route('portal.home'), navigate: false);
    }

    public function restart(): void
    {
        session()->forget('portal_challenge_id');
        $this->reset(['step', 'code', 'maskedDestination']);
    }
}; ?>

<section class="card p-6 xs:p-8" aria-labelledby="login-title">
    <h1 id="login-title" class="text-2xl font-semibold text-ink">Ingresar al portal</h1>

    @error('portal')
        <p class="mt-3 rounded-lg border border-line px-3 py-2 text-sm text-ink-2" role="alert">{{ $message }}</p>
    @enderror

    @if ($step === 'identify')
        <p class="mt-1 text-sm text-mute">Use su documento y su fecha de nacimiento. Le enviaremos un código de un solo uso por WhatsApp.</p>

        <form wire:submit="identify" class="mt-5 space-y-4" novalidate>
            <div>
                <label for="document-type" class="field-label">Tipo de documento</label>
                <select id="document-type" wire:model="documentType" class="field focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent">
                    <option value="dni">DNI</option>
                    <option value="ce">Carné de extranjería</option>
                    <option value="passport">Pasaporte</option>
                </select>
            </div>

            <div>
                <label for="document-number" class="field-label">Número de documento</label>
                <input id="document-number" type="text" inputmode="numeric" autocomplete="off" wire:model="documentNumber"
                    class="field focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent" @error('documentNumber') aria-invalid="true" aria-describedby="document-number-error" @enderror>
                @error('documentNumber')<p id="document-number-error" class="field-error" role="alert">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="birth-date" class="field-label">Fecha de nacimiento</label>
                <input id="birth-date" type="date" wire:model="birthDate" class="field focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent">
                @error('birthDate')<p class="field-error" role="alert">{{ $message }}</p>@enderror
            </div>

            <button type="submit" class="btn-primary w-full focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent" wire:loading.attr="disabled">Continuar</button>
        </form>
    @else
        <p class="mt-1 text-sm text-mute">Pida a recepción el código que se envió por WhatsApp al {{ $maskedDestination }}. Vence en {{ PatientPortal::CODE_TTL_MINUTES }} minutos.</p>

        <form wire:submit="verify" class="mt-5 space-y-4" novalidate>
            <div>
                <label for="otp-code" class="field-label">Código de 6 dígitos</label>
                <input id="otp-code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" wire:model="code"
                    class="field tracking-[0.3em] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent" @error('code') aria-invalid="true" @enderror>
                @error('code')<p class="field-error" role="alert">{{ $message }}</p>@enderror
            </div>

            <button type="submit" class="btn-primary w-full focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent" wire:loading.attr="disabled">Ingresar</button>
            <button type="button" wire:click="restart" class="btn-outline w-full focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent">Empezar de nuevo</button>
        </form>
    @endif
</section>

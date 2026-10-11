<?php

use App\Livewire\Forms\LoginForm;
use App\Models\User;
use App\Services\TrustedDevices;
use Illuminate\Support\Facades\Session;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.guest')] class extends Component
{
    public LoginForm $form;

    public function with(): array
    {
        $device = app(TrustedDevices::class)->findCurrent();

        return [
            'trustedDevice' => $device !== null,
            'pinUsers' => $device !== null
                ? User::query()
                    ->withoutGlobalScope('clinic')
                    ->where('clinic_id', $device->clinic_id)
                    ->where('is_active', true)
                    ->whereNotNull('pin_hash')
                    ->orderBy('name')
                    ->get(['name', 'email'])
                : collect(),
        ];
    }

    /**
     * Handle an incoming authentication request.
     */
    public function login(): void
    {
        $this->validate();

        $this->form->authenticate();

        Session::regenerate();

        $this->redirectIntended(default: route('dashboard', absolute: false), navigate: true);
    }
}; ?>

<div>
    <h1 class="text-2xl font-extrabold tracking-tight">Ingresa a tu consultorio</h1>
    <p class="mt-1 mb-6 text-sm text-mute">Usa el correo y la contraseña que te dio el administrador.</p>

    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form wire:submit="login" class="space-y-4" novalidate>
        <x-input name="form.email" id="email" label="Correo" type="email" wire:model="form.email" required autofocus autocomplete="username" />
        <x-input name="form.password" id="password" label="Contraseña" type="password" wire:model="form.password" required autocomplete="current-password" />

        <div class="flex items-center justify-between gap-3">
            <label for="remember" class="inline-flex items-center gap-2 text-sm text-ink-2">
                <input wire:model="form.remember" id="remember" type="checkbox" class="size-4 rounded-[4px] border-line-field text-accent focus:ring-accent">
                Recordarme
            </label>
            @if (Route::has('password.request'))
                <a href="{{ route('password.request') }}" wire:navigate class="text-sm font-medium text-accent hover:underline">¿Olvidaste tu contraseña?</a>
            @endif
        </div>

        <button type="submit" class="btn-primary w-full" wire:loading.attr="disabled">
            <span wire:loading.remove wire:target="login">Ingresar</span>
            <span wire:loading wire:target="login">Ingresando…</span>
        </button>
    </form>

    @if ($trustedDevice)
        <form method="POST" action="{{ route('login.pin') }}" class="mt-8 space-y-4 border-t border-line pt-6">
            @csrf
            <h2 class="text-sm font-bold text-ink">Entrar con PIN</h2>
            <p class="text-sm text-mute">Esta PC está habilitada. Elige tu usuario.</p>
            @if ($pinUsers->isEmpty())
                <p class="text-sm text-mute">Nadie configuró un PIN todavía.</p>
            @else
                <div>
                    <label for="pin_email" class="field-label">Usuario</label>
                    <select id="pin_email" name="email" class="field pr-9" required>
                        @foreach ($pinUsers as $pinUser)
                            <option value="{{ $pinUser->email }}">{{ $pinUser->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="pin" class="field-label">PIN</label>
                    <input id="pin" name="pin" type="password" inputmode="numeric" pattern="\d{4,6}" class="field" required @error('pin') aria-invalid="true" aria-describedby="pin-error" @enderror>
                    <x-field-error name="pin" id="pin-error" />
                </div>
                <button type="submit" class="btn-primary w-full">Entrar con PIN</button>
            @endif
        </form>
    @endif
</div>

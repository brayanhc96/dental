<?php

use App\Support\StaffPassword;
use App\Support\UserSessions;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function update(): void
    {
        $validated = $this->validate([
            'current_password' => ['required', 'current_password'],
            'password' => StaffPassword::rules(),
        ], [
            'password.regex' => StaffPassword::MESSAGE,
        ]);

        $user = Auth::user();
        $user->forceFill([
            'password' => $validated['password'],
            'must_change_password' => false,
        ])->save();

        UserSessions::revoke($user->id);

        $this->redirect(route('dashboard'), navigate: true);
    }
}; ?>

<div class="mx-auto max-w-md">
    <x-page-header title="Cambia tu contraseña" subtitle="El administrador te dio una clave temporal. Elige una propia para continuar." />

    <form wire:submit="update" class="card space-y-4 p-5">
        <x-input name="current_password" label="Contraseña actual" type="password" wire:model="current_password" required autocomplete="current-password" />
        <x-input name="password" label="Nueva contraseña" type="password" wire:model="password" required autocomplete="new-password" hint="Mínimo 10 caracteres, con letras y números." />
        <x-input name="password_confirmation" label="Confirmar contraseña" type="password" wire:model="password_confirmation" required autocomplete="new-password" />
        <button type="submit" class="btn-primary">Guardar y continuar</button>
    </form>
</div>

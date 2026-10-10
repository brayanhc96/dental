<?php

use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    public function mount(): void
    {
        $user = auth()->user();
        abort_unless($user?->can('users.manage') || $user?->can('audit.view'), 403);
    }
}; ?>

<div>
    <x-page-header title="Configuración" subtitle="Equipo y registro de actividad." />

    <div class="grid gap-3 sm:grid-cols-2">
        @can('users.manage')
            <a href="{{ route('settings.team.index') }}" wire:navigate class="card p-5 hover:border-accent">
                <h2 class="font-bold text-ink">Equipo</h2>
                <p class="mt-1 text-sm text-mute">Usuarios, roles y colores de agenda.</p>
            </a>
        @endcan
        @can('audit.view')
            <a href="{{ route('settings.audit.index') }}" wire:navigate class="card p-5 hover:border-accent">
                <h2 class="font-bold text-ink">Auditoría</h2>
                <p class="mt-1 text-sm text-mute">Quién hizo qué, en hora de Lima.</p>
            </a>
        @endcan
    </div>
</div>

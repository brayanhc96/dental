<?php

use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    public function mount(): void
    {
        $user = auth()->user();
        abort_unless(
            $user?->can('users.manage')
            || $user?->can('audit.view')
            || $user?->can('services.manage')
            || $user?->can('settings.manage')
            || $user?->can('display_screens.manage')
            || $user?->can('notifications.view'),
            403
        );
    }
}; ?>

<div>
    <x-page-header title="Configuración" subtitle="Equipo y registro de actividad." />

    <div class="grid gap-3 sm:grid-cols-2">
        @can('services.manage')
            <a href="{{ route('settings.services.index') }}" wire:navigate class="card p-5 hover:border-accent">
                <h2 class="font-bold text-ink">Servicios y precios</h2>
                <p class="mt-1 text-sm text-mute">Categorías, modo de cobro y precio de lista Normal.</p>
            </a>
        @endcan
        @can('settings.manage')
            <a href="{{ route('settings.schedule.index') }}" wire:navigate class="card p-5 hover:border-accent">
                <h2 class="font-bold text-ink">Horarios</h2>
                <p class="mt-1 text-sm text-mute">Horario de la clínica, sillones, feriados y horario por profesional.</p>
            </a>
        @endcan
        @can('settings.manage')
            <a href="{{ route('settings.messages.index') }}" wire:navigate class="card p-5 hover:border-accent">
                <h2 class="font-bold text-ink">Mensajes</h2>
                <p class="mt-1 text-sm text-mute">Textos de WhatsApp para recordatorios, controles y reactivación.</p>
            </a>
        @endcan
        @can('notifications.view')
            <a href="{{ route('settings.notifications.index') }}" wire:navigate class="card p-5 hover:border-accent">
                <h2 class="font-bold text-ink">Notificaciones</h2>
                <p class="mt-1 text-sm text-mute">Correos automáticos de citas, presupuestos y controles; SMTP y bitácora de envíos.</p>
            </a>
        @endcan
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
        @can('display_screens.manage')
            <a href="{{ route('settings.display-screens.index') }}" wire:navigate class="card p-5 hover:border-accent">
                <h2 class="font-bold text-ink">Sala de espera (TV)</h2>
                <p class="mt-1 text-sm text-mute">Pantallas del televisor, multimedia y enlace con token.</p>
            </a>
        @endcan
    </div>
</div>

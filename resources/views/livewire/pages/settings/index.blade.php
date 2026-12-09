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
            || $user?->can('medication_catalog.view')
            || $user?->can('prescriptions.write')
            || $user?->can('notifications.settings.read')
            || $user?->can('activity_journal.read')
            || $user?->can('leads.settings.read')
            || $user?->can('medical_reference.read')
            || $user?->can('migration_import.job.read'),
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
        @can('medication_catalog.view')
            <a href="{{ route('settings.medications.index') }}" wire:navigate class="card p-5 hover:border-accent" data-testid="config-medicamentos">
                <h2 class="font-bold text-ink">Medicamentos</h2>
                <p class="mt-1 text-sm text-mute">Vademécum de la clínica para autocompletar las recetas.</p>
            </a>
        @endcan
        @can('prescriptions.write')
            <a href="{{ route('settings.prescription-templates.index') }}" wire:navigate class="card p-5 hover:border-accent" data-testid="config-plantillas-receta">
                <h2 class="font-bold text-ink">Plantillas de receta</h2>
                <p class="mt-1 text-sm text-mute">Combinaciones favoritas de medicamentos para llenar una receta en un clic.</p>
            </a>
        @endcan
        @can('notifications.settings.read')
            <a href="{{ route('settings.notifications.index') }}" wire:navigate class="card p-5 hover:border-accent" data-testid="config-notificaciones">
                <h2 class="font-bold text-ink">Notificaciones por correo</h2>
                <p class="mt-1 text-sm text-mute">Avisos automáticos de citas y controles, y registro de envíos.</p>
            </a>
        @endcan
        @can('activity_journal.read')
            <a href="{{ route('activity-journal.index') }}" wire:navigate class="card p-5 hover:border-accent" data-testid="config-actividad">
                <h2 class="font-bold text-ink">Registro de actividad</h2>
                <p class="mt-1 text-sm text-mute">Historial que no se edita: citas, presupuestos, pagos, recetas y más.</p>
            </a>
        @endcan
        @can('leads.settings.read')
            <a href="{{ route('settings.leads.index') }}" wire:navigate class="card p-5 hover:border-accent" data-testid="config-formulario-web">
                <h2 class="font-bold text-ink">Formulario web</h2>
                <p class="mt-1 text-sm text-mute">Clave de entrada y límite diario de las solicitudes de la web.</p>
            </a>
        @endcan
        @can('medical_reference.read')
            <a href="{{ route('settings.medical-reference.index') }}" wire:navigate class="card p-5 hover:border-accent" data-testid="config-referencias-medicas">
                <h2 class="font-bold text-ink">Referencias médicas</h2>
                <p class="mt-1 text-sm text-mute">Listas de alergias, medicamentos, enfermedades y cirugías, con interacciones y contraindicaciones.</p>
            </a>
        @endcan
        @can('migration_import.job.read')
            <a href="{{ route('migration-import.index') }}" wire:navigate class="card p-5 hover:border-accent" data-testid="config-importar-pacientes">
                <h2 class="font-bold text-ink">Importar pacientes</h2>
                <p class="mt-1 text-sm text-mute">Trae tu lista desde Excel o CSV: primero revisas, luego confirmas.</p>
            </a>
        @endcan
    </div>
</div>

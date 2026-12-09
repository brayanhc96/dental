<?php

use App\Livewire\Actions\Logout;
use Livewire\Volt\Component;

new class extends Component
{
    public function logout(Logout $logout): void
    {
        $logout();

        $this->redirect('/', navigate: true);
    }

    /**
     * Ítems de navegación. Cada uno: [ruta, etiqueta, ícono Phosphor, en barra móvil, permisos (cualquiera basta) | null].
     * Las rutas que aún no existen se muestran como «Próximamente» (solo escritorio); los que el usuario no puede abrir se ocultan.
     * Caja agrupa también Cobros (patients.payment, payments.*), que cuelgan de la caja.
     */
    public function with(): array
    {
        $user = auth()->user();

        $items = [
            ['dashboard', 'Inicio', 'ph-house', true, null],
            ['appointments.index', 'Agenda', 'ph-calendar-dots', true, ['appointments.view_own', 'appointments.view_all']],
            ['waiting-room.panel', 'Sala de espera', 'ph-bell', false, ['appointments.manage']],
            ['patients.index', 'Pacientes', 'ph-users', true, ['patients.view']],
            ['patient-segments.index', 'Grupos', 'ph-tag', false, ['patient_segments.read']],
            ['recalls.index', 'Seguimiento', 'ph-chat-circle-dots', true, ['recalls.view']],
            ['orthodontics.index', 'Ortodoncia', 'ph-smiley', false, ['orthodontics.cases.read']],
            ['appointments.requests', 'Solicitudes', 'ph-tray', false, ['appointments.view_own', 'appointments.view_all']],
            ['leads.index', 'Prospectos', 'ph-user-plus', false, ['leads.read']],
            ['staff-tasks.index', 'Tareas del equipo', 'ph-list-checks', false, ['staff_tasks.read']],
            ['staff-attendance.index', 'Asistencia', 'ph-clock', false, ['staff_attendance.read']],
            ['cash.session', 'Caja', 'ph-cash-register', true, ['cash.open_close']],
            ['expenses.index', 'Gastos', 'ph-wallet', false, ['expenses.view']],
            ['treasury.index', 'Tesorería', 'ph-bank', false, ['treasury.read']],
            ['inventory.index', 'Inventario', 'ph-package', false, ['inventory.view']],
            ['suppliers.index', 'Proveedores', 'ph-truck', false, ['suppliers.view']],
            ['purchase-orders.index', 'Pedidos de compra', 'ph-clipboard-text', false, ['purchase_orders.view']],
            ['lab-orders.index', 'Laboratorio', 'ph-flask', false, ['lab_orders.view']],
            ['sales-documents.index', 'Comprobantes', 'ph-receipt', false, ['sales_documents.issue']],
            ['reports.index', 'Reportes', 'ph-chart-bar', true, ['reports.view']],
            ['accounting-export.index', 'Contador', 'ph-export', false, ['accounting_export.export.read']],
            ['data-protection.index', 'Protección de datos', 'ph-shield-check', false, ['gdpr.requests.read', 'gdpr.consents.read', 'gdpr.retention.read', 'gdpr.audit.read', 'gdpr.breaches.read']],
            ['settings.index', 'Configuración', 'ph-gear-six', true, ['users.manage', 'audit.view', 'services.manage', 'settings.manage', 'display_screens.manage', 'medication_catalog.view', 'prescriptions.write', 'activity_journal.read', 'leads.settings.read', 'medical_reference.write']],
        ];

        $requestsCount = $user === null ? 0 : \App\Models\Appointment::query()->visibleTo($user)->where('status', \App\Enums\AppointmentStatus::Requested->value)->count();
        $recallsCount = ($user !== null && $user->can('recalls.view')) ? app(\App\Services\RecallSequence::class)->dueCount() : 0;

        return ['requestsCount' => $requestsCount, 'recallsCount' => $recallsCount, 'items' => array_values(array_filter($items, function (array $item) use ($user): bool {
            [$route, , , , $permissions] = $item;

            // Placeholder (ruta inexistente): visible como «próximamente» en escritorio.
            if (! \Illuminate\Support\Facades\Route::has($route)) {
                return true;
            }

            return $permissions === null || ($user !== null && $user->canAny($permissions));
        }))];
    }
}; ?>

@php
    $active = fn (string $route) => request()->routeIs($route === 'dashboard' ? $route : Str::beforeLast($route, '.').'.*');
    // Caja agrupa Cobros: la ruta de cobro y el recibo también marcan Caja como activa.
    $isActive = fn (string $route) => $active($route)
        || ($route === 'cash.session' && request()->routeIs('patients.payment', 'payments.*'));
    $user = auth()->user();
@endphp

<div>
    {{-- Escritorio (≥ 900 px): barra lateral de 60 px --}}
    <nav aria-label="Principal" class="hidden nav:flex fixed inset-y-0 left-0 z-30 w-[60px] flex-col items-center gap-1 bg-rail py-3">
        <a href="{{ route('dashboard') }}" wire:navigate class="mb-3" aria-label="Inicio">
            <x-application-logo class="size-9" />
        </a>

        @foreach ($items as [$route, $label, $icon])
            <div class="group relative">
                @if (Route::has($route))
                    <a href="{{ route($route) }}" wire:navigate aria-label="{{ $label }}" @if ($isActive($route)) aria-current="page" @endif
                       @class(['grid size-11 place-items-center rounded-lg text-xl transition-colors',
                               'bg-[rgba(14,116,144,.18)] text-white' => $isActive($route),
                               'text-white/60 hover:bg-rail-hover hover:text-white' => ! $isActive($route)])>
                        <i class="ph-duotone {{ $icon }}" aria-hidden="true"></i>
                    </a>
                @else
                    <span aria-label="{{ $label }} (próximamente)" aria-disabled="true" class="grid size-11 place-items-center rounded-lg text-xl text-white/25">
                        <i class="ph-duotone {{ $icon }}" aria-hidden="true"></i>
                    </span>
                @endif
                @if ($route === 'recalls.index' && $recallsCount > 0)
                    <span class="absolute -right-1 -top-1 grid min-w-[18px] place-items-center rounded-full bg-accent px-1 text-[10px] font-bold text-white" aria-label="{{ $recallsCount }} pacientes por contactar">{{ $recallsCount }}</span>
                @endif
                @if ($route === 'appointments.requests' && $requestsCount > 0)
                    <span class="absolute -right-1 -top-1 grid min-w-[18px] place-items-center rounded-full bg-accent px-1 text-[10px] font-bold text-white" aria-label="{{ $requestsCount }} solicitudes pendientes">{{ $requestsCount }}</span>
                @endif
                <span role="tooltip" class="pointer-events-none absolute left-full top-1/2 ml-2 -translate-y-1/2 whitespace-nowrap rounded-sm bg-rail px-2 py-1 text-xs font-medium text-white opacity-0 transition-opacity duration-150 [@media(hover:hover)]:group-hover:opacity-100 group-focus-within:opacity-100">
                    {{ $label }}{{ Route::has($route) ? '' : ' · próximamente' }}
                </span>
            </div>
        @endforeach

        <div class="mt-auto flex flex-col items-center gap-1">
            <x-theme-toggle class="grid size-11 place-items-center rounded-lg text-xl text-white/60 hover:bg-rail-hover hover:text-white" />
            <button type="button" wire:click="logout" title="{{ $user->name }} · toca para salir" aria-label="Cerrar sesión de {{ $user->name }}"
                    class="mt-1 grid size-9 place-items-center rounded-full bg-accent text-sm font-bold text-white transition-transform active:scale-[.97]">
                {{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}
            </button>
        </div>
    </nav>

    {{-- Móvil (< 900 px): franja superior en flujo normal (no tapa contenido) con el cambio de tema. --}}
    <header class="nav:hidden flex h-12 items-center justify-between bg-rail px-4">
        <a href="{{ route('dashboard') }}" wire:navigate class="flex items-center" aria-label="Inicio">
            <x-application-logo class="size-7" />
        </a>
        <x-theme-toggle class="grid size-10 place-items-center rounded-lg text-xl text-white/70 hover:bg-rail-hover hover:text-white" />
    </header>

    {{-- Móvil (< 900 px): barra inferior de 5 accesos --}}
    <nav aria-label="Principal" class="nav:hidden fixed inset-x-0 bottom-0 z-30 grid grid-cols-5 bg-rail pb-[env(safe-area-inset-bottom)]">
        @foreach (array_filter($items, fn ($i) => $i[3] && Route::has($i[0])) as [$route, $label, $icon])
            @php $on = $isActive($route); @endphp
            <a href="{{ route($route) }}" wire:navigate
               @if ($on) aria-current="page" @endif
               @class(['flex h-16 flex-col items-center justify-center gap-0.5 text-[11px] font-medium',
                       'text-white' => $on, 'text-white/60' => ! $on])>
                <i @class(['ph-duotone text-[22px]', $icon, 'text-rail-accent' => $on]) aria-hidden="true"></i>
                {{ $label === 'Configuración' ? 'Ajustes' : $label }}
            </a>
        @endforeach
    </nav>
</div>

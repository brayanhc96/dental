<?php

use App\Enums\AppointmentStatus;
use App\Enums\QuoteStatus;
use App\Models\Appointment;
use App\Models\Quote;
use App\Support\ClinicClock;
use App\Support\Money;
use App\Support\MoneyFormatter;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

/**
 * Inicio (Oleada 5): citas de hoy y próximas (solo las que el usuario ve, visibleTo),
 * saldo pendiente total (solo payments.view) y acciones rápidas por permiso.
 */
new #[Layout('layouts.app')] class extends Component
{
    public function with(): array
    {
        $user = auth()->user();
        $dayStart = ClinicClock::today()->utc();
        $dayEnd = $dayStart->addDay();

        $base = fn () => Appointment::query()
            ->visibleTo($user)
            ->with(['patient:id,first_names,paternal_surname,maternal_surname,clinical_record_number', 'dentist:id,name'])
            ->whereNotIn('status', [AppointmentStatus::Cancelled->value, AppointmentStatus::NoShow->value]);

        $owed = null;

        if ($user?->can('payments.view')) {
            $raw = Quote::query()
                ->where('status', QuoteStatus::Accepted->value)
                ->selectRaw('COALESCE(SUM(total - paid_total), 0) AS owed')
                ->value('owed');
            $owed = MoneyFormatter::format(Money::of((string) $raw));
        }

        return [
            'today' => $base()->whereBetween('starts_at', [$dayStart, $dayEnd])->orderBy('starts_at')->get(),
            'upcoming' => $base()->where('starts_at', '>=', now())->orderBy('starts_at')->limit(5)->get(),
            'owed' => $owed,
            'canManage' => $user?->can('appointments.manage') ?? false,
            'canNewPatient' => $user?->can('patients.create') ?? false,
            'canCharge' => $user?->can('payments.create') ?? false,
            'todayLabel' => ClinicClock::now()->locale('es')->isoFormat('dddd D [de] MMMM'),
        ];
    }
}; ?>

<div>
    <x-page-header title="Inicio" subtitle="{{ \Illuminate\Support\Str::ucfirst($todayLabel) }}">
        <x-slot:actions>
            @if ($canManage)
                <a href="{{ route('appointments.index') }}" wire:navigate class="btn-outline">Agendar</a>
            @endif
            @if ($canNewPatient)
                <a href="{{ route('patients.create') }}" wire:navigate class="btn-outline">Nuevo paciente</a>
            @endif
            @if ($canCharge)
                <a href="{{ route('patients.index') }}" wire:navigate class="btn-primary">Cobrar</a>
            @endif
        </x-slot:actions>
    </x-page-header>

    <div class="grid gap-4 nav:grid-cols-3">
        <section class="card p-5 nav:col-span-2" aria-labelledby="today-title">
            <div class="mb-3 flex items-center justify-between">
                <h2 id="today-title" class="text-sm font-semibold uppercase tracking-wide text-mute">Citas de hoy</h2>
                <span class="text-sm text-mute tabular-nums">{{ $today->count() }}</span>
            </div>

            @if ($today->isEmpty())
                <x-empty-state icon="ph-calendar-blank" title="No hay citas hoy">
                    Las citas que tengas asignadas o que puedas ver aparecerán aquí.
                </x-empty-state>
            @else
                <ul class="divide-y divide-line">
                    @foreach ($today as $appointment)
                        <li class="flex flex-wrap items-center justify-between gap-2 py-3">
                            <div class="min-w-0">
                                <p class="font-semibold text-ink tabular-nums">
                                    {{ \App\Support\ClinicClock::toLocal($appointment->starts_at)->format('H:i') }}
                                    · <a href="{{ route('patients.show', $appointment->patient_id) }}" wire:navigate class="hover:underline">{{ $appointment->patient?->full_name }}</a>
                                </p>
                                <p class="text-xs text-mute">{{ $appointment->dentist?->name }} · {{ $appointment->status->label() }}</p>
                            </div>
                            @if ($appointment->status === \App\Enums\AppointmentStatus::InChair && auth()->user()?->can('clinical.view'))
                                <a href="{{ route('appointments.attend', $appointment) }}" wire:navigate class="btn-outline text-sm">Registrar atención</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <div class="space-y-4">
            <section class="card p-5" aria-labelledby="upcoming-title">
                <h2 id="upcoming-title" class="mb-3 text-sm font-semibold uppercase tracking-wide text-mute">Próximas citas</h2>
                @if ($upcoming->isEmpty())
                    <p class="text-sm text-mute">No hay próximas citas.</p>
                @else
                    <ul class="space-y-2 text-sm">
                        @foreach ($upcoming as $appointment)
                            <li>
                                <a href="{{ route('patients.show', $appointment->patient_id) }}" wire:navigate class="font-medium text-ink hover:underline">{{ $appointment->patient?->full_name }}</a>
                                <p class="text-xs text-mute tabular-nums">{{ \App\Support\ClinicClock::toLocal($appointment->starts_at)->format('d/m H:i') }}</p>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            @if ($owed !== null)
                <section class="card p-5" aria-labelledby="owed-title">
                    <h2 id="owed-title" class="mb-2 text-sm font-semibold uppercase tracking-wide text-mute">Saldo pendiente</h2>
                    <p class="text-2xl font-bold tabular-nums text-ink">{{ $owed }}</p>
                    <p class="mt-1 text-xs text-mute">Presupuestos aceptados sin cobrar, todos los pacientes.</p>
                </section>
            @endif
        </div>
    </div>
</div>

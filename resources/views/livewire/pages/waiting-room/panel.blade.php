<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Room;
use App\Services\AppointmentBookingService;
use App\Services\WaitingRoomService;
use App\Support\TvDisplayName;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    public ?int $roomId = null;

    public ?int $appointmentId = null;

    public function mount(): void
    {
        $this->authorize('create', Appointment::class);
        $this->roomId = Room::query()->where('is_active', true)->orderBy('sort_order')->value('id');
    }

    public function select(int $id): void
    {
        $appointment = Appointment::query()->findOrFail($id);
        $this->authorize('view', $appointment);
        $this->appointmentId = $appointment->id;
        $this->roomId = $appointment->room_id;
    }

    public function callNext(WaitingRoomService $waiting): void
    {
        $room = $this->room();
        $call = $waiting->callNext($room);
        $this->appointmentId = $call->appointment_id;
        $this->dispatch('toast', message: 'Paciente llamado.', type: 'ok');
    }

    public function recall(WaitingRoomService $waiting): void
    {
        $appointment = $this->selectedAppointment();
        $this->authorize('update', $appointment);
        $waiting->recall($appointment);
        $this->dispatch('toast', message: 'Llamado repetido.', type: 'ok');
    }

    public function startCare(AppointmentBookingService $booking): void
    {
        $appointment = $this->selectedAppointment();
        $this->authorize('transition', $appointment);
        $booking->transition($appointment, AppointmentStatus::InChair);
        $this->dispatch('toast', message: 'Atención iniciada.', type: 'ok');
    }

    public function finish(AppointmentBookingService $booking): void
    {
        $appointment = $this->selectedAppointment();
        $this->authorize('transition', $appointment);
        $booking->transition($appointment, AppointmentStatus::Completed);
        $this->dispatch('toast', message: 'Atención finalizada.', type: 'ok');
    }

    public function markNoShow(AppointmentBookingService $booking): void
    {
        $appointment = $this->selectedAppointment();
        $this->authorize('transition', $appointment);
        $booking->transition($appointment, AppointmentStatus::NoShow);
        $this->dispatch('toast', message: 'Marcado como no se presentó.', type: 'ok');
    }

    public function with(): array
    {
        $rooms = Room::query()->where('is_active', true)->orderBy('sort_order')->get();
        $appointments = $this->roomId
            ? app(WaitingRoomService::class)->todayAppointmentsForRoom(Room::query()->findOrFail($this->roomId))
            : collect();

        return [
            'rooms' => $rooms,
            'appointments' => $appointments,
            'selected' => $this->appointmentId
                ? Appointment::query()->with(['patient', 'dentist', 'room', 'service'])->find($this->appointmentId)
                : null,
        ];
    }

    private function room(): Room
    {
        return Room::query()->findOrFail($this->roomId);
    }

    private function selectedAppointment(): Appointment
    {
        return Appointment::query()->findOrFail($this->appointmentId);
    }
}; ?>

<div>
    <x-page-header title="Sala de espera" subtitle="Llamar pacientes y actualizar estados del día.">
        <x-slot:actions>
            @can('display_screens.manage')
                <a href="{{ route('settings.display-screens.index') }}" wire:navigate class="btn-outline text-sm">Pantallas TV</a>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <div class="grid gap-6 lg:grid-cols-[240px_1fr]">
        <aside class="card p-4 space-y-2">
            <p class="text-xs font-semibold uppercase tracking-wide text-muted">Consultorios</p>
            @foreach ($rooms as $room)
                <button type="button" wire:click="$set('roomId', {{ $room->id }})"
                    @class([
                        'w-full rounded-lg px-3 py-2 text-left text-sm font-medium transition',
                        $roomId === $room->id ? 'bg-accent text-white' : 'bg-surface hover:bg-line/40',
                    ])>
                    <span class="font-mono text-xs opacity-80">{{ $room->short_code }}</span>
                    <span class="block">{{ $room->name }}</span>
                </button>
            @endforeach
        </aside>

        <div class="space-y-4">
            <div class="flex flex-wrap gap-2">
                <button type="button" class="btn-primary" wire:click="callNext" wire:loading.attr="disabled">Llamar siguiente</button>
                <button type="button" class="btn-outline" wire:click="recall" @disabled(! $selected)>Volver a llamar</button>
                <button type="button" class="btn-outline" wire:click="startCare" @disabled(! $selected)>Iniciar atención</button>
                <button type="button" class="btn-outline" wire:click="finish" @disabled(! $selected)>Finalizar</button>
                <button type="button" class="btn-outline text-danger border-danger/30" wire:click="markNoShow" @disabled(! $selected)>No se presentó</button>
            </div>

            @if ($selected)
                <div class="card p-4 border-l-4 border-accent">
                    <p class="text-sm text-muted">Seleccionado</p>
                    <p class="text-lg font-semibold">{{ TvDisplayName::patient($selected->patient) }}</p>
                    <p class="text-sm">{{ TvDisplayName::professional($selected->dentist) }} · {{ $selected->room?->short_code }}</p>
                    <p class="text-sm text-muted mt-1">{{ $selected->status->label() }} · {{ fmt_time($selected->starts_at) }}</p>
                </div>
            @endif

            <div class="card overflow-hidden">
                <table class="w-full text-sm">
                    <thead class="bg-surface text-muted text-xs uppercase">
                        <tr>
                            <th class="px-4 py-2 text-left">Hora</th>
                            <th class="px-4 py-2 text-left">Paciente</th>
                            <th class="px-4 py-2 text-left">Profesional</th>
                            <th class="px-4 py-2 text-left">Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($appointments as $appointment)
                            <tr wire:key="appt-{{ $appointment->id }}" @class(['border-t border-line/50 cursor-pointer hover:bg-surface/80', 'bg-accent/5' => $appointmentId === $appointment->id]) wire:click="select({{ $appointment->id }})">
                                <td class="px-4 py-2 font-mono">{{ fmt_time($appointment->starts_at) }}</td>
                                <td class="px-4 py-2">{{ TvDisplayName::patient($appointment->patient) }}</td>
                                <td class="px-4 py-2">{{ TvDisplayName::professional($appointment->dentist) }}</td>
                                <td class="px-4 py-2">
                                    @php $tone = WaitingRoomService::tvStatusColor($appointment->status); @endphp
                                    <span @class([
                                        'inline-flex rounded-full px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide',
                                        'bg-ok/15 text-ok' => $tone === 'ok',
                                        'bg-warn/15 text-warn' => $tone === 'warn',
                                        'bg-accent/15 text-accent' => $tone === 'accent',
                                    ])>{{ WaitingRoomService::tvStatusLabel($appointment->status) }}</span>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-8 text-center text-muted">Sin citas hoy en este consultorio.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

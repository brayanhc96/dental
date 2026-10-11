<?php

use App\Enums\AppointmentStatus;
use App\Exceptions\DomainRuleException;
use App\Models\Appointment;
use App\Models\OnlineBookingRequest;
use App\Services\AppointmentBookingService;
use App\Support\ClinicClock;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

/**
 * Bandeja de solicitudes web (M12, Oleada 6C): citas requested que el usuario puede ver (visibleTo).
 * Confirmar pasa la cita a confirmed; rechazar la cancela con motivo. El calendario no cambia.
 */
new #[Layout('layouts.app')] class extends Component
{
    public string $reason = '';

    public ?int $rejectingId = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('appointments.view_own') || auth()->user()?->can('appointments.view_all'), 403);
    }

    public function confirm(int $id, AppointmentBookingService $bookings): void
    {
        $appointment = $this->visible($id);

        try {
            $bookings->transition($appointment, AppointmentStatus::Confirmed);
        } catch (DomainRuleException) {
            $this->addError('form', 'Esa solicitud ya no se puede confirmar.');

            return;
        }

        OnlineBookingRequest::query()->where('appointment_id', $appointment->id)->update(['status' => 'confirmed', 'decided_at' => now()]);
        session()->flash('status', 'Solicitud confirmada.');
    }

    public function reject(int $id, AppointmentBookingService $bookings): void
    {
        $this->resetErrorBag();
        $reason = trim($this->reason);

        if (mb_strlen($reason) < 3) {
            $this->addError('reason', 'Indica el motivo del rechazo.');

            return;
        }

        $appointment = $this->visible($id);
        $bookings->transition($appointment, AppointmentStatus::Cancelled, $reason);
        OnlineBookingRequest::query()->where('appointment_id', $appointment->id)->update([
            'status' => 'rejected',
            'decision_reason' => mb_substr($reason, 0, 255),
            'decided_at' => now(),
        ]);

        $this->reason = '';
        $this->rejectingId = null;
        session()->flash('status', 'Solicitud rechazada.');
    }

    private function visible(int $id): Appointment
    {
        return Appointment::query()->visibleTo(auth()->user())->whereKey($id)
            ->where('status', AppointmentStatus::Requested->value)->firstOrFail();
    }

    public function with(): array
    {
        return [
            'requests' => Appointment::query()
                ->visibleTo(auth()->user())
                ->with(['patient:id,first_names,paternal_surname,maternal_surname,clinical_record_number,phone_e164', 'dentist:id,name'])
                ->where('status', AppointmentStatus::Requested->value)
                ->orderBy('starts_at')
                ->get(),
        ];
    }
}; ?>

<div>
    <x-page-header title="Solicitudes web" subtitle="Reservas recibidas desde la web. Confirma o rechaza con motivo." />

    @if (session('status'))
        <p class="mb-4 rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif
    @error('form')
        <p class="mb-4 rounded-lg border border-danger bg-danger-50 px-4 py-3 text-sm text-danger" role="alert">{{ $message }}</p>
    @enderror

    @if ($requests->isEmpty())
        <div class="card">
            <x-empty-state icon="ph-tray" title="No hay solicitudes pendientes">
                Las reservas de la web aparecerán aquí para confirmarlas.
            </x-empty-state>
        </div>
    @else
        <ul class="space-y-3">
            @foreach ($requests as $request)
                <li class="card p-4">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="font-semibold text-ink">{{ $request->patient?->full_name }}</p>
                            <p class="text-sm text-ink-2 tabular-nums">{{ \App\Support\ClinicClock::toLocal($request->starts_at)->format('d/m/Y H:i') }} · {{ $request->dentist?->name }}</p>
                            @if ($request->reason)
                                <p class="mt-1 text-sm text-mute">{{ $request->reason }}</p>
                            @endif
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" class="btn-primary" wire:click="confirm({{ $request->id }})" wire:loading.attr="disabled">Confirmar</button>
                            <button type="button" class="btn-outline" wire:click="$set('rejectingId', {{ $request->id }})" aria-expanded="{{ $rejectingId === $request->id ? 'true' : 'false' }}">Rechazar</button>
                        </div>
                    </div>

                    @if ($rejectingId === $request->id)
                        <div class="mt-4 grid gap-3 border-t border-line pt-4 sm:grid-cols-[1fr_auto]">
                            <x-input name="reason" label="Motivo del rechazo" wire:model="reason" maxlength="255" />
                            <div class="flex items-end">
                                <button type="button" class="btn-outline" wire:click="reject({{ $request->id }})" wire:loading.attr="disabled">Confirmar rechazo</button>
                            </div>
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</div>

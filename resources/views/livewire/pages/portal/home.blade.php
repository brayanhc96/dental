<?php

use App\Enums\PaymentStatus;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Quote;
use App\Services\PatientPortal;
use App\Support\ClinicClock;
use App\Support\MoneyFormatter;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.portal')] class extends Component
{
    public string $phone = '';

    public string $email = '';

    public function mount(PatientPortal $portal): void
    {
        $patient = $portal->current();
        abort_if($patient === null, 403);

        $this->phone = (string) $patient->phone_e164;
        $this->email = (string) $patient->email;
    }

    private function patient(PatientPortal $portal): Patient
    {
        $patient = $portal->current();
        abort_if($patient === null, 403);

        return $patient;
    }

    public function cancel(int $appointmentId, PatientPortal $portal): void
    {
        $error = $portal->cancelAppointment($this->patient($portal), $appointmentId);

        if ($error === null) {
            session()->flash('status', 'Su cita fue cancelada.');
        } else {
            session()->flash('cancel_error', $error);
        }
    }

    public function saveContact(PatientPortal $portal): void
    {
        $validated = $this->validate([
            'phone' => ['nullable', 'regex:/^\+?[0-9 ]{9,15}$/'],
            'email' => ['nullable', 'email', 'max:150'],
        ], [
            'phone.regex' => 'Ingrese un número válido (9 a 15 dígitos).',
            'email.email' => 'Ingrese un correo válido.',
        ]);

        $portal->updateContact($this->patient($portal), $validated['phone'] ?: null, $validated['email'] ?: null);
        session()->flash('status', 'Sus datos de contacto se actualizaron.');
    }

    public function logout(PatientPortal $portal): void
    {
        $portal->signOut();
        $this->redirect(route('portal.login'), navigate: false);
    }

    public function with(PatientPortal $portal): array
    {
        $patient = $this->patient($portal);
        $appointments = $portal->appointmentsFor($patient);

        return [
            'patient' => $patient,
            'appointments' => $appointments,
            'quotes' => Quote::query()->where('patient_id', $patient->id)->whereNotNull('sent_at')->orderByDesc('sent_at')->limit(20)->get(),
            'payments' => Payment::query()->where('patient_id', $patient->id)->where('status', PaymentStatus::Valid->value)->orderByDesc('paid_at')->limit(20)->get(),
            'cancelMinHours' => (int) config('public_api.online_cancel_min_hours', 12),
            'today' => ClinicClock::today(),
        ];
    }
}; ?>

<div class="space-y-5">
    <header class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-ink">Hola, {{ $patient->first_names }}</h1>
            <p class="text-sm text-mute">Sus citas, presupuestos y pagos del consultorio.</p>
        </div>
        <button type="button" wire:click="logout" class="btn-outline text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent">Salir</button>
    </header>

    @if (session('status'))
        <p class="card px-4 py-3 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif

    <section class="card space-y-4 p-5" aria-labelledby="appointments-title">
        <h2 id="appointments-title" class="text-sm font-semibold uppercase tracking-wide text-mute">Mis citas</h2>

        @if (session('cancel_error'))
            <p class="rounded-lg border border-line px-3 py-2 text-sm text-ink-2" role="alert">{{ session('cancel_error') }}</p>
        @endif

        <div>
            <h3 class="mb-2 text-sm font-semibold text-ink">Próximas</h3>
            @forelse ($appointments['upcoming'] as $appointment)
                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-line py-3 text-sm">
                    <span class="tabular-nums text-ink">{{ \App\Support\ClinicClock::toLocal($appointment->starts_at)->format('d/m/Y H:i') }}</span>
                    <span class="text-ink-2">{{ $appointment->status->label() }}</span>
                    @if (in_array($appointment->status->value, ['requested', 'scheduled', 'confirmed'], true))
                        <button type="button" wire:click="cancel({{ $appointment->id }})" wire:confirm="¿Desea cancelar esta cita?"
                            class="btn-outline text-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent">Cancelar cita</button>
                    @endif
                </div>
            @empty
                <p class="text-sm text-mute">No tiene citas próximas. Para agendar, escríbanos por WhatsApp al consultorio.</p>
            @endforelse
            <p class="mt-2 text-xs text-mute">Las citas se pueden cancelar hasta {{ $cancelMinHours }} horas antes.</p>
        </div>

        <div>
            <h3 class="mb-2 text-sm font-semibold text-ink">Anteriores</h3>
            @forelse ($appointments['past'] as $appointment)
                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-line py-3 text-sm">
                    <span class="tabular-nums text-ink-2">{{ \App\Support\ClinicClock::toLocal($appointment->starts_at)->format('d/m/Y H:i') }}</span>
                    <span class="text-ink-2">{{ $appointment->status->label() }}</span>
                </div>
            @empty
                <p class="text-sm text-mute">Aún no hay citas anteriores.</p>
            @endforelse
        </div>
    </section>

    <section class="card p-5" aria-labelledby="quotes-title">
        <h2 id="quotes-title" class="mb-3 text-sm font-semibold uppercase tracking-wide text-mute">Mis presupuestos</h2>
        @forelse ($quotes as $quote)
            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-line py-3 text-sm">
                <span class="text-ink">Presupuesto {{ $quote->number }}</span>
                <span class="text-ink-2">{{ $quote->status->label() }}</span>
                <span class="tabular-nums text-ink">{{ MoneyFormatter::format($quote->total) }}</span>
            </div>
        @empty
            <p class="text-sm text-mute">No tiene presupuestos enviados.</p>
        @endforelse
    </section>

    <section class="card p-5" aria-labelledby="payments-title">
        <h2 id="payments-title" class="mb-3 text-sm font-semibold uppercase tracking-wide text-mute">Mis pagos</h2>
        @forelse ($payments as $payment)
            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-line py-3 text-sm">
                <span class="text-ink">{{ $payment->number }} · {{ $payment->method->label() }}</span>
                <span class="tabular-nums text-ink-2">{{ $payment->paid_at->timezone(config('clinic.timezone'))->format('d/m/Y') }}</span>
                <span class="tabular-nums text-ink">{{ MoneyFormatter::format($payment->amount) }}</span>
            </div>
        @empty
            <p class="text-sm text-mute">Aún no hay pagos registrados.</p>
        @endforelse
    </section>

    <section class="card p-5" aria-labelledby="contact-title">
        <h2 id="contact-title" class="mb-3 text-sm font-semibold uppercase tracking-wide text-mute">Mis datos de contacto</h2>
        <form wire:submit="saveContact" class="grid gap-4 sm:grid-cols-2" novalidate>
            <div>
                <label for="contact-phone" class="field-label">Celular (WhatsApp)</label>
                <input id="contact-phone" type="tel" wire:model="phone" autocomplete="tel" class="field focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent">
                @error('phone')<p class="field-error" role="alert">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="contact-email" class="field-label">Correo</label>
                <input id="contact-email" type="email" wire:model="email" autocomplete="email" class="field focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent">
                @error('email')<p class="field-error" role="alert">{{ $message }}</p>@enderror
            </div>
            <div class="sm:col-span-2 flex justify-end">
                <button type="submit" class="btn-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent">Guardar datos</button>
            </div>
        </form>
        <p class="mt-3 text-xs text-mute">Para corregir su documento o fecha de nacimiento, acuda al consultorio.</p>
    </section>
</div>

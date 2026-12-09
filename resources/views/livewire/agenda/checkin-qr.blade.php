<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Services\Agenda\CheckinTokens;
use App\Support\ClinicClock;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

/**
 * QR de llegada de una cita (réplica DentalPin `CheckinQrDialog`). Solo para citas Programadas o
 * Confirmadas y con permiso para cambiar su estado. Cada apertura genera un código nuevo de 15 min.
 */
new class extends Component
{
    #[Locked]
    public int $appointmentId;

    public bool $open = false;

    #[Locked]
    public string $svg = '';

    #[Locked]
    public string $url = '';

    #[Locked]
    public string $expiresAt = '';

    public function generate(CheckinTokens $tokens): void
    {
        $appointment = Appointment::query()->findOrFail($this->appointmentId);
        $this->authorize('transition', $appointment);

        if (! in_array($appointment->status, [AppointmentStatus::Scheduled, AppointmentStatus::Confirmed], true)) {
            $this->addError('checkin', 'El QR de llegada solo está disponible para citas programadas o confirmadas.');

            return;
        }

        $minted = $tokens->mint($appointment);
        $this->url = $minted['url'];
        $this->svg = $tokens->qrSvg($minted['url'], 224);
        $this->expiresAt = ClinicClock::toLocal($minted['expires_at'])->format('H:i');
        $this->open = true;
    }

    public function close(): void
    {
        $this->reset(['open', 'svg', 'url', 'expiresAt']);
    }
}; ?>

<div>
    @if (! $open)
        <button type="button" class="btn-outline h-9 px-3 text-xs" wire:click="generate" wire:loading.attr="disabled">
            <i class="ph-duotone ph-qr-code" aria-hidden="true"></i>
            QR de llegada
        </button>
        <x-field-error name="checkin" />
    @else
        <div class="mt-2 rounded-lg border border-line bg-card p-4 text-center" x-data="{ copied: false }">
            <div class="mx-auto w-fit rounded-md bg-white p-2" aria-label="Código QR de llegada" role="img">
                {!! $svg !!}
            </div>
            <p class="mt-3 text-sm text-mute">
                El paciente escanea este código con su celular para registrar su llegada.
                Vence a las <span class="num font-medium text-ink">{{ $expiresAt }}</span> (15 minutos).
            </p>
            <div class="mt-3 flex flex-wrap justify-center gap-2">
                <button type="button" class="btn-outline h-9 px-3 text-xs"
                        x-on:click="navigator.clipboard?.writeText(@js($url)).then(() => { copied = true; setTimeout(() => copied = false, 2000) })">
                    <i class="ph-duotone ph-link" aria-hidden="true"></i>
                    <span x-text="copied ? 'Enlace copiado' : 'Copiar enlace'">Copiar enlace</span>
                </button>
                <button type="button" class="btn-outline h-9 px-3 text-xs" wire:click="generate">Generar otro</button>
                <button type="button" class="btn-ghost h-9 px-3 text-xs" wire:click="close">Ocultar</button>
            </div>
        </div>
    @endif
</div>

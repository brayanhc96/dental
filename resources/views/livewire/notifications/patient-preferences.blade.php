<?php

use App\Enums\NotificationType;
use App\Models\Patient;
use App\Services\NotificationSettingsService;
use Livewire\Volt\Component;

/*
 * Avisos por correo que acepta el paciente (réplica DentalPin `PatientNotificationPrefs`).
 * Ver: notifications.preferences.read · Cambiar: notifications.preferences.write.
 */
new class extends Component
{
    public Patient $patient;

    public bool $emailEnabled = true;

    /** @var array<string, bool> */
    public array $types = [];

    public bool $saved = false;

    public function mount(Patient $patient, NotificationSettingsService $service): void
    {
        abort_unless(auth()->user()?->can('notifications.preferences.read'), 403);
        $this->patient = $patient;

        $prefs = $service->preferencesFor($patient);
        $this->emailEnabled = $prefs?->email_enabled ?? true;
        foreach (NotificationType::cases() as $type) {
            $this->types[$type->value] = $prefs?->allows($type->value) ?? true;
        }
    }

    public function save(NotificationSettingsService $service): void
    {
        abort_unless(auth()->user()?->can('notifications.preferences.write'), 403);

        $service->updatePreferences($this->patient, $this->emailEnabled, $this->types);
        $this->saved = true;
    }

    public function with(): array
    {
        return [
            'options' => NotificationType::cases(),
            'canWrite' => (bool) auth()->user()?->can('notifications.preferences.write'),
        ];
    }
}; ?>

<section class="card mt-4 p-5" aria-labelledby="notif-prefs-title" data-testid="preferencias-avisos">
    <h2 id="notif-prefs-title" class="mb-1 text-sm font-semibold uppercase tracking-wide text-mute">Avisos por correo</h2>
    <p class="mb-3 text-sm text-ink-2">
        @if ($patient->email)
            Se envían a <span class="break-all font-medium text-ink">{{ $patient->email }}</span>.
        @else
            El paciente no tiene correo registrado: no recibirá avisos.
        @endif
        @if ($patient->do_not_contact)
            <span class="font-medium text-danger">Marcado «no contactar»: no se le envía nada.</span>
        @endif
    </p>

    <form wire:submit="save" class="space-y-3" novalidate>
        <label class="flex items-center gap-2 text-sm font-medium text-ink">
            <input type="checkbox" wire:model.live="emailEnabled" class="size-4 accent-accent" @disabled(! $canWrite)> Acepta recibir correos
        </label>

        <fieldset class="grid gap-2 sm:grid-cols-2" @disabled(! $canWrite || ! $emailEnabled)>
            <legend class="sr-only">Tipos de aviso</legend>
            @foreach ($options as $option)
                <label @class(['flex items-center gap-2 text-sm', 'text-ink' => $emailEnabled, 'text-mute' => ! $emailEnabled])>
                    <input type="checkbox" wire:model="types.{{ $option->value }}" class="size-4 accent-accent"> {{ $option->label() }}
                </label>
            @endforeach
        </fieldset>

        @if ($canWrite)
            <div class="flex items-center justify-end gap-3">
                @if ($saved)<span class="text-sm text-ink-2" role="status">Preferencias guardadas.</span>@endif
                <button type="submit" class="btn-outline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent" data-testid="guardar-preferencias">Guardar preferencias</button>
            </div>
        @endif
    </form>
</section>

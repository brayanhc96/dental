<?php

use App\Models\PatientLoginChallenge;
use App\Services\PatientPortal;
use App\Support\WhatsAppLink;
use Illuminate\Support\Facades\Crypt;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

/** Bandeja de códigos del portal pendientes de entregar por WhatsApp (entrega asistida, permiso portal_codes.deliver). */
new #[Layout('layouts.app')] class extends Component
{
    public function mount(): void
    {
        abort_unless(auth()->user()?->can('portal_codes.deliver'), 403);
    }

    public function markDelivered(int $challengeId): void
    {
        abort_unless(auth()->user()?->can('portal_codes.deliver'), 403);

        PatientLoginChallenge::query()
            ->whereKey($challengeId)
            ->where('delivery_status', 'assisted_pending')
            ->update(['delivery_status' => 'delivered']);
    }

    public function with(PatientPortal $portal): array
    {
        $items = PatientLoginChallenge::query()
            ->with('patient:id,first_names,paternal_surname,birth_date,phone_e164,guardian_phone_e164')
            ->where('status', PatientLoginChallenge::STATUS_PENDING)
            ->where('delivery_status', 'assisted_pending')
            ->where('expires_at', '>', now())
            ->whereNotNull('code_cipher')
            ->orderBy('created_at')
            ->get()
            ->map(function (PatientLoginChallenge $challenge) use ($portal) {
                $code = Crypt::decryptString((string) $challenge->code_cipher);
                $digits = $portal->destinationFor($challenge->patient);
                $text = "Su código de acceso al portal del consultorio es {$code}. Vence en ".PatientPortal::CODE_TTL_MINUTES.' minutos. No lo comparta.';

                return [
                    'id' => $challenge->id,
                    'name' => $challenge->patient->first_names.' '.$challenge->patient->paternal_surname,
                    'expires' => $challenge->expires_at->timezone(config('clinic.timezone'))->format('H:i'),
                    'url' => $digits === null ? null : WhatsAppLink::url($digits, $text),
                ];
            });

        return ['items' => $items];
    }
}; ?>

<div class="space-y-6">
    <header>
        <h1 class="text-2xl font-semibold text-ink">Códigos del portal por WhatsApp</h1>
        <p class="text-sm text-mute">Envíe el código al paciente con el enlace. El código caduca según la hora indicada.</p>
    </header>

    @if ($items->isEmpty())
        <x-empty-state icon="ph-key" title="No hay códigos pendientes">
            Cuando un paciente pida acceso al portal, el código aparecerá aquí.
        </x-empty-state>
    @else
        <ul class="card divide-y divide-line">
            @foreach ($items as $item)
                <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm">
                    <div>
                        <p class="font-medium text-ink">{{ $item['name'] }}</p>
                        <p class="text-xs text-mute tabular-nums">Vence a las {{ $item['expires'] }}</p>
                    </div>
                    <div class="flex items-center gap-2">
                        @if ($item['url'])
                            <a href="{{ $item['url'] }}" target="_blank" rel="noopener noreferrer" class="btn-outline text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent">Enviar por WhatsApp</a>
                        @else
                            <span class="text-xs text-mute">Sin celular válido</span>
                        @endif
                        <button type="button" wire:click="markDelivered({{ $item['id'] }})" class="btn-outline text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent">Marcar enviado</button>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</div>

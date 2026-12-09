<?php

use App\Services\Leads\LeadSettingsService;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    public string $daily_cap = '';

    /** Clave recién generada: se muestra una sola vez y no se guarda en ningún lado. */
    public ?string $newKey = null;

    public ?string $notice = null;

    public function mount(LeadSettingsService $settings): void
    {
        abort_unless(auth()->user()?->can('leads.settings.read'), 403);
        $this->daily_cap = (string) $settings->getOrCreate($this->clinicId())->daily_cap;
    }

    public function saveCap(LeadSettingsService $settings): void
    {
        $this->authorizeWrite();
        $validated = $this->validate(
            ['daily_cap' => ['required', 'integer', 'min:0', 'max:'.LeadSettingsService::MAX_CAP]],
            ['daily_cap.*' => 'Escribe un número entre 0 y '.LeadSettingsService::MAX_CAP.'.'],
        );
        $settings->updateCap($this->clinicId(), (int) $validated['daily_cap']);
        $this->notice = 'Límite diario guardado.';
    }

    public function rotate(LeadSettingsService $settings): void
    {
        $this->authorizeWrite();
        $this->newKey = $settings->rotateKey($this->clinicId())['plaintext'];
        $this->notice = null;
    }

    public function setActive(bool $active, LeadSettingsService $settings): void
    {
        $this->authorizeWrite();
        $settings->setKeyActive($this->clinicId(), $active);
        $this->notice = $active ? 'Entrada activada.' : 'Entrada desactivada: el formulario web dejará de aceptar solicitudes.';
    }

    public function forgetKey(): void
    {
        $this->newKey = null;
    }

    private function authorizeWrite(): void
    {
        abort_unless(auth()->user()?->can('leads.settings.write'), 403);
    }

    private function clinicId(): int
    {
        return (int) auth()->user()->clinic_id;
    }

    public function with(LeadSettingsService $settings): array
    {
        $row = $settings->getOrCreate($this->clinicId());

        return [
            'cap' => $row->daily_cap,
            'today' => $settings->todayCount($row),
            'key' => $settings->key($this->clinicId()),
            'canWrite' => (bool) auth()->user()?->can('leads.settings.write'),
            'intakeUrl' => route('leads.public.intake'),
        ];
    }
}; ?>

<div>
    <x-page-header title="Formulario web" subtitle="Clave de entrada y límite diario para las solicitudes que la web de la clínica envía a este sistema." :back="route('settings.index')" />

    @if ($notice)
        <p class="mb-4 rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink" role="status">{{ $notice }}</p>
    @endif

    <div class="grid gap-4 nav:grid-cols-2">
        <section class="card min-w-0 p-5" aria-labelledby="limite-titulo">
            <h2 id="limite-titulo" class="font-bold text-ink">Límite diario</h2>
            <p class="mt-1 text-2xl font-bold tabular-nums text-ink" data-testid="medidor-hoy">
                @if ($cap > 0)
                    {{ $today }} de {{ $cap }} hoy
                @else
                    {{ $today }} hoy (sin límite)
                @endif
            </p>
            @if ($cap > 0 && $today >= $cap)
                <p class="mt-1 text-sm text-warn">La entrada está en pausa hasta mañana: se alcanzó el límite de hoy.</p>
            @endif
            @if ($canWrite)
                <form wire:submit="saveCap" class="mt-4 flex flex-wrap items-end gap-3" novalidate>
                    <div class="w-40">
                        <x-input name="daily_cap" label="Solicitudes al día" type="number" min="0" max="5000" wire:model="daily_cap" hint="0 = sin límite." />
                    </div>
                    <button type="submit" class="btn-primary" data-testid="guardar-limite">Guardar límite</button>
                </form>
                <p class="mt-2 text-xs text-mute">Bajar el límite por debajo del número de hoy bloquea la entrada al instante.</p>
            @endif
        </section>

        <section class="card min-w-0 p-5" aria-labelledby="clave-titulo">
            <h2 id="clave-titulo" class="font-bold text-ink">Clave de entrada</h2>
            @if ($key)
                <dl class="mt-2 grid grid-cols-2 gap-2 text-sm">
                    <dt class="text-mute">Prefijo</dt><dd class="font-mono text-ink" data-testid="prefijo-clave">{{ $key->key_prefix }}…</dd>
                    <dt class="text-mute">Estado</dt><dd class="{{ $key->is_active ? 'text-ok' : 'text-danger' }}">{{ $key->is_active ? 'Activa' : 'Desactivada' }}</dd>
                    <dt class="text-mute">Último uso</dt><dd class="text-ink">{{ $key->last_used_at ? fmt_datetime($key->last_used_at) : 'Nunca' }}</dd>
                </dl>
            @else
                <p class="mt-2 text-sm text-mute">Todavía no hay clave: la entrada está cerrada hasta que crees una.</p>
            @endif

            @if ($newKey)
                <div class="mt-4 rounded-lg border border-warn bg-warn-50 p-3" role="alert">
                    <p class="text-sm font-semibold text-ink">Copia esta clave ahora: solo se muestra una vez.</p>
                    <p class="mt-2 break-all font-mono text-xs text-ink" data-testid="clave-nueva">{{ $newKey }}</p>
                    <button type="button" class="btn-ghost mt-2 text-xs" wire:click="forgetKey">Ya la copié</button>
                </div>
            @endif

            @if ($canWrite)
                <div class="mt-4 flex flex-wrap gap-2">
                    <button type="button" class="btn-outline" wire:click="rotate"
                            wire:confirm="La clave actual dejará de funcionar de inmediato. La web fallará hasta que pegues la nueva clave. ¿Continuar?"
                            data-testid="rotar-clave">Generar / rotar clave</button>
                    @if ($key)
                        @if ($key->is_active)
                            <button type="button" class="btn-ghost" wire:click="setActive(false)">Desactivar entrada</button>
                        @else
                            <button type="button" class="btn-ghost" wire:click="setActive(true)">Activar entrada</button>
                        @endif
                    @endif
                </div>
                <p class="mt-2 text-xs text-mute">Rotar la clave corta al instante una clave filtrada. Recuerda pegar la nueva en tu web.</p>
            @else
                <p class="mt-4 text-xs text-mute">No tienes permiso para cambiar esta configuración.</p>
            @endif
        </section>

        <section class="card min-w-0 p-5 nav:col-span-2" aria-labelledby="integracion-titulo">
            <h2 id="integracion-titulo" class="font-bold text-ink">Cómo conectar la web</h2>
            <p class="mt-1 text-sm text-mute">Las solicitudes cuyo teléfono o correo ya es de un paciente no crean una solicitud nueva: se añaden a Seguimiento para llamar hoy.</p>
            <p class="mt-3 text-sm"><span class="text-mute">URL de entrada:</span> <span class="break-all font-mono text-ink" data-testid="url-entrada">{{ $intakeUrl }}</span></p>
            <pre class="mt-3 overflow-x-auto rounded-lg bg-bg p-3 font-mono text-xs text-ink">POST {{ $intakeUrl }}
X-Lead-Key: lk_…
Content-Type: application/json

{"full_name": "Nombre Apellido", "phone": "987654321", "email": null,
 "motive": "Limpieza", "description": null,
 "availability_days": ["mon", "wed"], "availability_slot": "morning",
 "website": ""}</pre>
            <p class="mt-2 text-xs text-mute">Envíalo desde el servidor de la web (WordPress, Zapier, n8n). Si lo envías desde el navegador, la clave queda visible en la página y solo te protegen los límites.</p>
        </section>
    </div>
</div>

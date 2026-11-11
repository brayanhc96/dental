<?php

use App\Enums\NotificationEvent;
use App\Models\Clinic;
use App\Models\NotificationLog;
use App\Support\NotificationSettings;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    public bool $enabled = false;

    /** @var array<string, bool> */
    public array $events = [];

    public string $host = '';

    public int $port = 587;

    public string $username = '';

    /** Solo escritura: nunca se rellena con el valor guardado. */
    public string $password = '';

    public string $encryption = 'tls';

    public string $from_address = '';

    public string $from_name = '';

    public bool $hasPassword = false;

    #[Url(as: 'estado')]
    public string $statusFilter = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('notifications.view'), 403);

        $settings = NotificationSettings::for($this->clinic());
        $smtp = $settings->smtp();

        $this->enabled = $settings->enabled();
        foreach (NotificationEvent::cases() as $event) {
            $this->events[$event->value] = $settings->eventPreference($event);
        }
        $this->host = $smtp['host'];
        $this->port = $smtp['port'];
        $this->username = $smtp['username'];
        $this->encryption = $smtp['encryption'];
        $this->from_address = $smtp['from_address'];
        $this->from_name = $smtp['from_name'];
        $this->hasPassword = $settings->hasStoredPassword();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function save(): void
    {
        abort_unless(auth()->user()?->can('notifications.manage'), 403);

        $validated = $this->validate([
            'host' => ['nullable', 'string', 'max:150', 'regex:/^[A-Za-z0-9.\-]*$/'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'username' => ['nullable', 'string', 'max:150'],
            'password' => ['nullable', 'string', 'max:200'],
            'encryption' => ['required', Rule::in(['tls', 'ssl', 'none'])],
            'from_address' => ['nullable', 'email:rfc', 'max:150'],
            'from_name' => ['nullable', 'string', 'max:80'],
        ], [
            'host.regex' => 'Escriba solo el servidor (por ejemplo smtp.midominio.pe), sin http ni espacios.',
            'port.between' => 'El puerto debe estar entre 1 y 65535.',
            'from_address.email' => 'Escriba un correo válido.',
        ]);

        NotificationSettings::save(
            $this->clinic() ?? abort(404),
            $this->enabled,
            array_map(fn ($value) => (bool) $value, $this->events),
            $validated,
        );

        $this->password = '';
        $this->hasPassword = NotificationSettings::for($this->clinic())->hasStoredPassword();
        session()->flash('status', 'Notificaciones guardadas.');
    }

    public function with(): array
    {
        $logs = NotificationLog::query()
            ->with('patient:id,first_names,paternal_surname,maternal_surname')
            ->when($this->statusFilter !== '', fn ($query) => $query->where('status', $this->statusFilter))
            ->latest('id')
            ->paginate(15);

        return [
            'logs' => $logs,
            'canManage' => auth()->user()?->can('notifications.manage') ?? false,
            'eventCases' => NotificationEvent::cases(),
            'statusLabels' => [
                NotificationLog::QUEUED => 'En cola',
                NotificationLog::SENT => 'Enviado',
                NotificationLog::FAILED => 'Fallido',
                NotificationLog::SKIPPED => 'Omitido',
            ],
        ];
    }

    private function clinic(): ?Clinic
    {
        return Clinic::query()->find(auth()->user()?->clinic_id);
    }
}; ?>

<div class="space-y-6">
    <header>
        <h1 class="text-2xl font-semibold text-ink">Notificaciones automáticas</h1>
        <p class="text-sm text-mute">Correos al paciente por citas, presupuestos y controles. WhatsApp sigue siendo un enlace que se abre a mano. Los textos se editan en <a href="{{ route('settings.messages.index') }}" wire:navigate class="underline">Mensajes</a>.</p>
    </header>

    @if (session('status'))
        <p class="card px-4 py-3 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif

    @if ($canManage)
        <form wire:submit="save" class="grid gap-6 lg:grid-cols-2" novalidate>
            <section class="card space-y-4 p-5" aria-labelledby="events-title">
                <h2 id="events-title" class="text-sm font-semibold uppercase tracking-wide text-mute">Qué se envía</h2>

                <label class="flex items-center gap-2 text-sm font-medium text-ink">
                    <input type="checkbox" wire:model="enabled" class="size-4 accent-accent"> Enviar correos automáticos
                </label>
                <p class="text-xs text-mute">Apagado por defecto. Los pacientes sin correo, sin autorización de correo o marcados como «no contactar» no reciben nada.</p>

                <ul class="space-y-2">
                    @foreach ($eventCases as $event)
                        <li>
                            <label class="flex items-center gap-2 text-sm text-ink">
                                <input type="checkbox" wire:model="events.{{ $event->value }}" class="size-4 accent-accent"> {{ $event->label() }}
                            </label>
                        </li>
                    @endforeach
                </ul>
            </section>

            <section class="card space-y-4 p-5" aria-labelledby="smtp-title">
                <h2 id="smtp-title" class="text-sm font-semibold uppercase tracking-wide text-mute">Servidor de correo (SMTP)</h2>
                <p class="text-xs text-mute">Si lo deja vacío se usa el correo del sistema. La contraseña se guarda cifrada en la base de datos, no en archivos.</p>

                <x-input name="host" label="Servidor" wire:model="host" hint="Ejemplo: smtp.midominio.pe" />
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-input name="port" label="Puerto" type="number" wire:model="port" />
                    <x-select name="encryption" label="Seguridad" wire:model="encryption" :placeholder="null">
                        <option value="tls">TLS (587)</option>
                        <option value="ssl">SSL (465)</option>
                        <option value="none">Ninguna</option>
                    </x-select>
                </div>
                <x-input name="username" label="Usuario" wire:model="username" autocomplete="off" />
                <x-input name="password" label="Contraseña" type="password" wire:model="password" autocomplete="new-password"
                    :hint="$hasPassword ? 'Ya hay una guardada. Déjela vacía para conservarla.' : null" />
                <x-input name="from_address" label="Correo remitente" type="email" wire:model="from_address" />
                <x-input name="from_name" label="Nombre del remitente" wire:model="from_name" maxlength="80" />
            </section>

            <div class="flex justify-end lg:col-span-2">
                <button type="submit" class="btn-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent">Guardar</button>
            </div>
        </form>
    @endif

    <section class="card overflow-hidden" aria-labelledby="log-title">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-4 py-3">
            <h2 id="log-title" class="text-sm font-semibold uppercase tracking-wide text-mute">Bitácora de envíos</h2>
            <x-select name="statusFilter" label="Estado" wire:model.live="statusFilter" placeholder="Todos">
                @foreach ($statusLabels as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </x-select>
        </div>

        @if ($logs->isEmpty())
            <x-empty-state icon="ph-envelope-simple" title="Sin envíos todavía">Cuando se envíe un correo automático aparecerá aquí.</x-empty-state>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="text-xs uppercase tracking-wide text-mute">
                        <tr>
                            <th class="px-4 py-2 font-semibold">Fecha</th>
                            <th class="px-4 py-2 font-semibold">Evento</th>
                            <th class="px-4 py-2 font-semibold">Paciente</th>
                            <th class="px-4 py-2 font-semibold">Estado</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($logs as $log)
                            <tr>
                                <td class="whitespace-nowrap px-4 py-2 text-ink-2">{{ \App\Support\ClinicClock::toLocal($log->created_at)->format('d/m/Y H:i') }}</td>
                                <td class="px-4 py-2 text-ink">{{ NotificationEvent::tryFrom($log->event)?->label() ?? $log->event }}</td>
                                <td class="px-4 py-2 text-ink-2">{{ $log->patient?->full_name ?? '—' }}</td>
                                <td class="px-4 py-2 text-ink-2">
                                    {{ $statusLabels[$log->status] ?? $log->status }}
                                    @if ($log->error)
                                        <span class="block text-xs text-mute">{{ $log->error }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-line px-4 py-3">{{ $logs->links() }}</div>
        @endif
    </section>
</div>

<?php

use App\Enums\CommunicationStatus;
use App\Enums\NotificationType;
use App\Models\CommunicationMessage;
use App\Models\Patient;
use App\Services\NotificationGateway;
use App\Services\NotificationSettingsService;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

/*
 * Notificaciones por correo (réplica DentalPin `settings/notifications` + registro de envíos).
 * Ajustes: notifications.settings.read (ver) / .write (cambiar). Registro: notifications.logs.read.
 */
new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    #[Url(as: 'vista')]
    public string $tab = 'avisos';

    /** @var array<string, array{enabled: bool, auto_send: bool, hours_before?: int|string}> */
    public array $settings = [];

    #[Url(as: 'estado')]
    public string $status = '';

    #[Url(as: 'tipo')]
    public string $type = '';

    public string $search = '';

    public string $from = '';

    public string $to = '';

    public function mount(NotificationSettingsService $service): void
    {
        abort_unless(auth()->user()?->can('notifications.settings.read'), 403);
        $this->settings = $service->clinicSettings((int) auth()->user()->clinic_id);

        if (! in_array($this->tab, ['avisos', 'registro'], true) || ($this->tab === 'registro' && ! auth()->user()->can('notifications.logs.read'))) {
            $this->tab = 'avisos';
        }
    }

    public function selectTab(string $tab): void
    {
        if ($tab === 'registro' && ! auth()->user()?->can('notifications.logs.read')) {
            return;
        }
        if (in_array($tab, ['avisos', 'registro'], true)) {
            $this->tab = $tab;
        }
    }

    public function save(NotificationSettingsService $service): void
    {
        abort_unless(auth()->user()?->can('notifications.settings.write'), 403);

        try {
            $this->settings = $service->updateClinicSettings((int) auth()->user()->clinic_id, $this->settings);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }

        $this->resetErrorBag();
        session()->flash('status', 'Ajustes de notificaciones guardados.');
    }

    public function retry(int $id, NotificationGateway $gateway): void
    {
        abort_unless(auth()->user()?->can('notifications.send') && auth()->user()->can('notifications.logs.read'), 403);

        $message = CommunicationMessage::query()->findOrFail($id);
        session()->flash('status', $gateway->retry($message) ? 'Correo puesto de nuevo en cola.' : 'Solo se reintentan correos fallidos.');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['status', 'type', 'search', 'from', 'to'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset(['status', 'type', 'search', 'from', 'to']);
        $this->resetPage();
    }

    private function validDate(string $value): ?CarbonImmutable
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            return CarbonImmutable::createFromFormat('Y-m-d', $value, ClinicClock::timezone())->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    public function with(): array
    {
        $user = auth()->user();
        $canLogs = (bool) $user?->can('notifications.logs.read');
        $data = [
            'types' => NotificationType::cases(),
            'statuses' => CommunicationStatus::cases(),
            'canWrite' => (bool) $user?->can('notifications.settings.write'),
            'canLogs' => $canLogs,
            'canRetry' => $canLogs && (bool) $user?->can('notifications.send'),
            'messages' => null,
            'totals' => [],
            'hasFilters' => false,
        ];

        if (! $canLogs || $this->tab !== 'registro') {
            return $data;
        }

        $status = CommunicationStatus::tryFrom($this->status);
        $type = NotificationType::tryFrom($this->type);
        $from = $this->validDate($this->from);
        $to = $this->validDate($this->to);

        $base = CommunicationMessage::query()
            ->when($type, fn ($q) => $q->where('template_key', $type->value))
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from->utc()))
            ->when($to, fn ($q) => $q->where('created_at', '<', $to->addDay()->utc()))
            ->when(trim($this->search) !== '', fn ($q) => $q->whereIn('patient_id', Patient::query()->search(trim($this->search))->select('id')));

        $counts = (clone $base)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $data['totals'] = collect(CommunicationStatus::cases())
            ->mapWithKeys(fn (CommunicationStatus $s) => [$s->value => (int) ($counts[$s->value] ?? 0)])
            ->all();

        $data['messages'] = (clone $base)
            ->when($status, fn ($q) => $q->where('status', $status->value))
            ->with('patient:id,clinic_id,first_names,paternal_surname,maternal_surname,clinical_record_number,deleted_at')
            ->latest('created_at')
            ->latest('id')
            ->paginate(20);

        $data['hasFilters'] = $status !== null || $type !== null || $from !== null || $to !== null || trim($this->search) !== '';

        return $data;
    }
}; ?>

<div>
    <x-page-header title="Notificaciones por correo" subtitle="Avisos automáticos al paciente: confirmación, recordatorio y cancelación de citas, y aviso de control." :back="route('settings.index')" />

    @if (session('status'))
        <p class="card mb-4 px-4 py-3 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif

    @if ($canLogs)
        <div role="tablist" aria-label="Secciones de notificaciones" class="mb-4 flex gap-1 overflow-x-auto border-b border-line"
             x-on:keydown.right.prevent="($event.target.nextElementSibling ?? $el.firstElementChild).focus()"
             x-on:keydown.left.prevent="($event.target.previousElementSibling ?? $el.lastElementChild).focus()">
            @foreach (['avisos' => 'Avisos', 'registro' => 'Registro de envíos'] as $key => $label)
                <button type="button" role="tab" id="tab-{{ $key }}" aria-controls="panel-{{ $key }}"
                    aria-selected="{{ $tab === $key ? 'true' : 'false' }}" tabindex="{{ $tab === $key ? '0' : '-1' }}"
                    wire:click="selectTab('{{ $key }}')" data-testid="tab-{{ $key }}"
                    @class(['-mb-px whitespace-nowrap border-b-2 px-4 py-2 text-sm font-medium focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent',
                        'border-accent text-ink' => $tab === $key,
                        'border-transparent text-mute hover:text-ink' => $tab !== $key])>{{ $label }}</button>
            @endforeach
        </div>
    @endif

    @if ($tab === 'avisos')
        <section role="tabpanel" id="panel-avisos" aria-labelledby="tab-avisos" tabindex="0">
            <form wire:submit="save" class="space-y-4" novalidate>
                <div class="card divide-y divide-line">
                    @foreach ($types as $option)
                        @php($key = $option->value)
                        <div class="grid gap-3 p-4 sm:grid-cols-[1fr_auto] sm:items-center" wire:key="ajuste-{{ $key }}" data-testid="ajuste-{{ $key }}">
                            <div>
                                <h2 class="font-semibold text-ink">{{ $option->label() }}</h2>
                                <p class="text-sm text-mute">{{ $option->description() }}</p>
                            </div>
                            <div class="flex flex-wrap items-center gap-4 text-sm">
                                <label class="flex items-center gap-2 text-ink">
                                    <input type="checkbox" wire:model.live="settings.{{ $key }}.enabled" class="size-4 accent-accent" @disabled(! $canWrite)> Activo
                                </label>
                                <label @class(['flex items-center gap-2', 'text-ink' => $settings[$key]['enabled'] ?? false, 'text-mute' => ! ($settings[$key]['enabled'] ?? false)])>
                                    <input type="checkbox" wire:model="settings.{{ $key }}.auto_send" class="size-4 accent-accent" @disabled(! $canWrite || ! ($settings[$key]['enabled'] ?? false))> Envío automático
                                </label>
                                @if (array_key_exists('hours_before', $settings[$key] ?? []))
                                    <div class="flex items-center gap-2">
                                        <label for="horas-{{ $key }}" class="text-ink">Horas antes</label>
                                        <input id="horas-{{ $key }}" type="number" min="1" max="168" inputmode="numeric" wire:model="settings.{{ $key }}.hours_before"
                                            class="field w-20 py-1 tabular-nums" @disabled(! $canWrite || ! ($settings[$key]['enabled'] ?? false))
                                            @error('settings.'.$key.'.hours_before') aria-invalid="true" aria-describedby="horas-{{ $key }}-error" @enderror>
                                    </div>
                                @endif
                            </div>
                            @error('settings.'.$key.'.hours_before')<p id="horas-{{ $key }}-error" class="field-error sm:col-span-2" role="alert">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                </div>

                <div class="card p-4 text-sm text-ink-2">
                    <p>Los correos salen desde la cola del sistema (se envían en el siguiente minuto). Solo se envían si el paciente tiene correo, no está marcado «no contactar» y acepta ese tipo de aviso (ficha del paciente → Datos).</p>
                    <p class="mt-2">Para cambiar el texto de un correo, cree en <a href="{{ route('settings.messages.index') }}" wire:navigate class="font-medium text-accent underline-offset-2 hover:underline">Mensajes</a> uno con el identificador
                        @foreach ($types as $option)<span class="font-mono text-xs">{{ $option->templateKey() }}</span>{{ $loop->last ? '' : ', ' }}@endforeach.
                        Si lo desactiva, ese correo deja de enviarse.</p>
                </div>

                @if ($canWrite)
                    <div class="flex justify-end">
                        <button type="submit" class="btn-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent" data-testid="guardar-ajustes">Guardar ajustes</button>
                    </div>
                @endif
            </form>
        </section>
    @endif

    @if ($tab === 'registro' && $canLogs)
        <section role="tabpanel" id="panel-registro" aria-labelledby="tab-registro" tabindex="0">
            <div class="mb-4 flex flex-wrap gap-2" aria-label="Totales por estado">
                <button type="button" wire:click="$set('status', '')" @class(['rounded-full border px-3 py-1 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent', 'border-accent text-ink' => $status === '', 'border-line text-ink-2' => $status !== ''])>
                    Todos <span class="tabular-nums">({{ array_sum($totals) }})</span>
                </button>
                @foreach ($statuses as $option)
                    <button type="button" wire:click="$set('status', '{{ $option->value }}')" data-testid="total-{{ $option->value }}"
                        @class(['rounded-full border px-3 py-1 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent', 'border-accent text-ink' => $status === $option->value, 'border-line text-ink-2' => $status !== $option->value])>
                        {{ $option->label() }} <span class="tabular-nums">({{ $totals[$option->value] ?? 0 }})</span>
                    </button>
                @endforeach
            </div>

            <form class="card mb-4 grid gap-3 p-4 sm:grid-cols-2 nav:grid-cols-5 nav:items-end" role="search" aria-label="Filtrar envíos" novalidate>
                <x-input name="search" label="Buscar paciente" placeholder="Nombre, DNI o celular" wire:model.live.debounce.300ms="search" />
                <x-select name="type" label="Tipo de aviso" wire:model.live="type" :placeholder="null">
                    <option value="">Todos los tipos</option>
                    @foreach ($types as $option)
                        <option value="{{ $option->value }}">{{ $option->label() }}</option>
                    @endforeach
                </x-select>
                <x-date name="from" label="Desde" wire:model.live="from" />
                <x-date name="to" label="Hasta" wire:model.live="to" />
                <div class="flex items-center pb-1">
                    @if ($hasFilters)
                        <button type="button" class="btn-ghost text-sm" wire:click="clearFilters">Limpiar filtros</button>
                    @endif
                </div>
            </form>

            @if ($messages === null || $messages->isEmpty())
                <div class="card mb-4">
                    <x-empty-state icon="ph-envelope-simple" title="No hay envíos con estos filtros">Los avisos aparecen aquí cuando se agenda o cancela una cita, llega la hora del recordatorio o se crea un control.</x-empty-state>
                </div>
            @else
                {{-- relative: los textos sr-only (absolutos) de la tabla quedan dentro del scroll y no ensanchan la página en móvil. --}}
                <div class="card relative mb-4 overflow-x-auto">
                    <table class="w-full min-w-[900px] text-left text-sm">
                        <caption class="sr-only">Registro de correos enviados, en cola, fallidos u omitidos</caption>
                        <thead class="border-b border-line text-xs uppercase tracking-wide text-mute">
                            <tr>
                                <th scope="col" class="px-4 py-3 font-medium">Fecha</th>
                                <th scope="col" class="px-4 py-3 font-medium">Paciente</th>
                                <th scope="col" class="px-4 py-3 font-medium">Aviso</th>
                                <th scope="col" class="px-4 py-3 font-medium">Para</th>
                                <th scope="col" class="px-4 py-3 font-medium">Estado</th>
                                <th scope="col" class="px-4 py-3 font-medium">Detalle</th>
                                <th scope="col" class="px-4 py-3"><span class="sr-only">Acciones</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($messages as $message)
                                @php($kind = \App\Enums\NotificationType::tryFrom($message->template_key))
                                <tr class="border-t border-line" wire:key="envio-{{ $message->id }}" data-testid="envio-{{ $message->id }}">
                                    <td class="whitespace-nowrap px-4 py-3 tabular-nums">{{ ClinicClock::toLocal($message->created_at)->format('d/m/Y H:i') }}</td>
                                    <td class="px-4 py-3">
                                        @if ($message->patient)
                                            @if ($message->patient->trashed())
                                                <span class="text-ink">{{ $message->patient->full_name }}</span>
                                            @else
                                                <a href="{{ route('patients.show', $message->patient) }}" wire:navigate class="font-medium text-ink hover:text-accent">{{ $message->patient->full_name }}</a>
                                            @endif
                                            <p class="text-xs text-mute">{{ $message->patient->clinical_record_number }}</p>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td class="px-4 py-3">
                                        <span class="text-ink">{{ $kind?->label() ?? $message->template_key }}</span>
                                        @if ($message->subject)<p class="max-w-xs truncate text-xs text-mute" title="{{ $message->subject }}">{{ $message->subject }}</p>@endif
                                    </td>
                                    <td class="break-all px-4 py-3">{{ $message->to_address ?: '—' }}</td>
                                    <td class="px-4 py-3"><x-badge-status :status="$message->status" /></td>
                                    <td class="px-4 py-3 text-xs text-ink-2">
                                        @if ($message->status === CommunicationStatus::Sent && $message->sent_at)
                                            Enviado {{ ClinicClock::toLocal($message->sent_at)->format('d/m/Y H:i') }}
                                        @elseif ($reason = CommunicationStatus::reasonLabel($message->error_message))
                                            <span class="line-clamp-2" title="{{ $message->error_message }}">{{ $reason }}</span>
                                        @endif
                                        @if ($message->attempts > 0)
                                            <p class="text-mute">Intentos: {{ $message->attempts }} de {{ $message->max_attempts }}</p>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        @if ($canRetry && $message->status === CommunicationStatus::Failed)
                                            <button type="button" class="btn-outline text-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent" wire:click="retry({{ $message->id }})" data-testid="reintentar-{{ $message->id }}">Reintentar</button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="mb-4">{{ $messages->links() }}</div>
            @endif
        </section>
    @endif
</div>

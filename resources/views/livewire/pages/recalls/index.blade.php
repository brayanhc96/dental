<?php

use App\Enums\RecallChannel;
use App\Enums\RecallOutcome;
use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\ContactLog;
use App\Models\Quote;
use App\Models\Recall;
use App\Services\MessageRenderer;
use App\Services\RecallSequence;
use App\Services\RecallService;
use App\Support\ClinicClock;
use App\Support\WhatsAppLink;
use Carbon\CarbonImmutable;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    /** Pestañas: por_contactar, reactivar, lista, presupuestos, post_atencion. */
    public const TABS = [
        'por_contactar' => 'Por contactar',
        'reactivar' => 'Reactivar (6+ meses)',
        'lista' => 'Lista mensual',
        'presupuestos' => 'Presupuestos no aceptados',
        'post_atencion' => 'Post-atención',
    ];

    #[Url(as: 'tab', history: true)]
    public string $tab = 'por_contactar';

    #[Url(as: 'mes')]
    public string $month = '';

    public function mount(MessageRenderer $renderer): void
    {
        abort_unless(auth()->user()?->can('recalls.view'), 403);
        $renderer->ensureDefaults();
        $this->tab = array_key_exists($this->tab, self::TABS) ? $this->tab : 'por_contactar';
        if ($this->month === '') {
            $this->month = ClinicClock::today()->format('Y-m');
        }
    }

    public function selectTab(string $tab): void
    {
        if (array_key_exists($tab, self::TABS)) {
            $this->tab = $tab;
        }
    }

    /** Registra el clic en WhatsApp (la URL se abre en el navegador del usuario). */
    public function logContact(int $patientId, string $templateKey): void
    {
        abort_unless(auth()->user()?->can('recalls.manage'), 403);
        abort_unless(in_array($templateKey, ['recall_notice_1', 'recall_notice_2', 'recall_notice_3', 'reactivacion'], true), 422);

        ContactLog::query()->create([
            'patient_id' => $patientId,
            'user_id' => auth()->id(),
            'channel' => 'whatsapp',
            'template_key' => $templateKey,
            'contacted_at' => now(),
        ]);
    }

    public function snoozeRecall(int $recallId, int $months = 1): void
    {
        abort_unless(auth()->user()?->can('recalls.manage'), 403);
        $recall = Recall::query()->findOrFail($recallId);
        abort_unless((int) $recall->clinic_id === (int) auth()->user()->clinic_id, 403);
        app(RecallService::class)->snooze($recall, $months, null, auth()->id());
    }

    public function logAttempt(int $recallId, string $channel, string $outcome): void
    {
        abort_unless(auth()->user()?->can('recalls.manage'), 403);
        $recall = Recall::query()->findOrFail($recallId);
        abort_unless((int) $recall->clinic_id === (int) auth()->user()->clinic_id, 403);
        $channelEnum = RecallChannel::tryFrom($channel);
        $outcomeEnum = RecallOutcome::tryFrom($outcome);
        abort_if($channelEnum === null || $outcomeEnum === null, 422);
        app(RecallService::class)->logAttempt($recall, [
            'channel' => $channelEnum->value,
            'outcome' => $outcomeEnum->value,
        ], auth()->id());
    }

    public function with(MessageRenderer $renderer, RecallSequence $sequence, RecallService $recalls): array
    {
        $today = ClinicClock::today();
        $months = $sequence->clinicMonths();
        $clinic = Clinic::query()->find(auth()->user()->clinic_id);
        $clinicName = $clinic?->trade_name ?? 'la clínica';
        $canManage = auth()->user()?->can('recalls.manage') ?? false;
        $bookingUrl = route('public.booking');

        $rows = collect();
        $quotes = collect();

        if ($this->tab === 'por_contactar' || $this->tab === 'reactivar') {
            $reactivar = $this->tab === 'reactivar';
            $rows = $sequence->candidates($months, $today)
                ->where('status', $reactivar ? 'exhausted' : 'due')
                ->values()
                ->map(function (array $row) use ($renderer, $clinicName, $bookingUrl, $reactivar) {
                    $key = $reactivar ? 'reactivacion' : RecallSequence::TEMPLATE_PREFIX.$row['notice'];
                    $body = $renderer->bodyFor($key);
                    $text = $body === null ? null : $renderer->render($body, [
                        'paciente' => $row['patient']->first_names,
                        'clinica' => $clinicName,
                        'cuando' => $row['due_on']->format('d/m/Y'),
                        'servicio' => 'su control dental',
                        'doctor' => '',
                        'enlace' => $bookingUrl,
                    ]);

                    return $row + [
                        'key' => $key,
                        'url' => $text === null ? null : WhatsAppLink::url($row['patient']->phone_e164, $text),
                        'disabled_template' => $body === null,
                    ];
                });
        }

        if ($this->tab === 'presupuestos') {
            $quotes = Quote::query()
                ->with('patient:id,first_names,paternal_surname')
                ->whereNotNull('sent_at')
                ->whereNull('accepted_at')
                ->orderBy('sent_at')
                ->limit(100)
                ->get();
        }

        // Métricas del mes: contactados y agendaron (cita creada tras el primer contacto del mes).
        $monthStart = $today->startOfMonth()->utc();
        $monthEnd = $today->endOfMonth()->utc();
        $firstContacts = ContactLog::query()
            ->whereBetween('contacted_at', [$monthStart, $monthEnd])
            ->selectRaw('patient_id, MIN(contacted_at) as first_at')
            ->groupBy('patient_id')
            ->get();

        $scheduled = $firstContacts->filter(fn ($row) => Appointment::query()
            ->where('patient_id', $row->patient_id)
            ->where('created_at', '>=', $row->first_at)
            ->exists()
        )->count();

        $list = collect();
        if ($this->tab === 'lista') {
            $dueMonth = CarbonImmutable::parse($this->month.'-01')->startOfMonth()->toDateString();
            $list = Recall::query()
                ->with('patient:id,first_names,paternal_surname,phone_e164')
                ->where('due_month', $dueMonth)
                // priority es texto: orderBy alfabético pondría «low» antes que «normal».
                ->orderByRaw("CASE priority WHEN 'high' THEN 0 WHEN 'normal' THEN 1 ELSE 2 END")
                ->orderBy('id')
                ->limit(200)
                ->get();
        }

        $dashboard = $recalls->dashboardStats();

        return [
            'tabs' => self::TABS,
            'rows' => $rows,
            'quotes' => $quotes,
            'list' => $list,
            'canManage' => $canManage,
            'months' => $months,
            'metrics' => [
                'contacted' => $firstContacts->count(),
                'scheduled' => $scheduled,
            ],
            'dashboard' => $dashboard,
        ];
    }
}; ?>

<div class="space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-ink">Seguimiento</h1>
            <p class="text-sm text-mute">Controles y reactivación. Avisos a los 0, 20 y 65 días del vencimiento ({{ $months }} meses desde la última visita).</p>
        </div>
        <a href="{{ route('settings.messages.index') }}" wire:navigate class="btn-outline text-sm">Editar mensajes</a>
    </header>

    <dl class="grid grid-cols-2 gap-3 lg:grid-cols-4 lg:max-w-4xl">
        <div class="card p-4"><dt class="text-xs text-mute">Contactados este mes</dt><dd class="text-2xl font-semibold tabular-nums text-ink">{{ $metrics['contacted'] }}</dd></div>
        <div class="card p-4"><dt class="text-xs text-mute">Agendaron tras contactar</dt><dd class="text-2xl font-semibold tabular-nums text-ink">{{ $metrics['scheduled'] }}</dd></div>
        <div class="card p-4"><dt class="text-xs text-mute">Vencen este mes</dt><dd class="text-2xl font-semibold tabular-nums text-ink">{{ $dashboard['due_this_month'] }}</dd></div>
        <div class="card p-4"><dt class="text-xs text-mute">Atrasados</dt><dd class="text-2xl font-semibold tabular-nums text-ink">{{ $dashboard['overdue'] }}</dd></div>
        <div class="card p-4"><dt class="text-xs text-mute">Citas enlazadas (mes)</dt><dd class="text-2xl font-semibold tabular-nums text-ink">{{ $dashboard['scheduled_this_month'] }}</dd></div>
        <div class="card p-4"><dt class="text-xs text-mute">Hechos (mes)</dt><dd class="text-2xl font-semibold tabular-nums text-ink">{{ $dashboard['completed_this_month'] }}</dd></div>
    </dl>

    <nav class="flex flex-wrap gap-2" role="tablist" aria-label="Secciones de seguimiento">
        @foreach ($tabs as $key => $label)
            <button type="button" role="tab" wire:click="selectTab('{{ $key }}')"
                aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                class="rounded-full border px-3 py-1.5 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent {{ $tab === $key ? 'border-accent bg-accent/10 text-ink' : 'border-line text-ink-2' }}">
                {{ $label }}
            </button>
        @endforeach
    </nav>

    @if ($tab === 'por_contactar' || $tab === 'reactivar')
        @if ($rows->isEmpty())
            <x-empty-state icon="ph-chat-circle-dots" title="No hay pacientes en esta lista">
                @if ($tab === 'por_contactar')
                    Nadie tiene un control vencido que deba avisarse hoy. Aparecerán aquí según la última visita.
                @else
                    Ningún paciente completó la secuencia de avisos sin volver.
                @endif
            </x-empty-state>
        @else
            <div class="card overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <caption class="sr-only">{{ $tabs[$tab] }}</caption>
                    <thead class="text-xs uppercase text-mute">
                        <tr>
                            <th scope="col" class="px-4 py-3">Paciente</th>
                            <th scope="col" class="px-4 py-3">Vence</th>
                            <th scope="col" class="px-4 py-3">Días de atraso</th>
                            <th scope="col" class="px-4 py-3">Avisos</th>
                            <th scope="col" class="px-4 py-3">Acción</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr class="border-t border-line">
                                <td class="px-4 py-3 text-ink">{{ $row['patient']->first_names }} {{ $row['patient']->paternal_surname }}</td>
                                <td class="px-4 py-3 tabular-nums text-ink-2">{{ $row['due_on']->format('d/m/Y') }}</td>
                                <td class="px-4 py-3 tabular-nums text-ink-2">{{ max(0, $row['days_overdue']) }}</td>
                                <td class="px-4 py-3 tabular-nums text-ink-2">{{ $row['notices_sent'] }} de 3</td>
                                <td class="px-4 py-3">
                                    @if ($row['disabled_template'])
                                        <span class="text-xs text-mute">Plantilla desactivada en Mensajes</span>
                                    @elseif (! $row['url'])
                                        <span class="text-xs text-mute">Sin celular válido</span>
                                    @elseif (! $canManage)
                                        <span class="text-xs text-mute">Sin permiso para contactar</span>
                                    @else
                                        <a href="{{ $row['url'] }}" target="_blank" rel="noopener noreferrer"
                                            wire:click="logContact({{ $row['patient']->id }}, '{{ $row['key'] }}')"
                                            class="btn-outline text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent">Enviar por WhatsApp</a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endif

    @if ($tab === 'presupuestos')
        @if ($quotes->isEmpty())
            <x-empty-state icon="ph-receipt" title="No hay presupuestos pendientes">
                Aquí aparecen los presupuestos enviados que todavía no fueron aceptados.
            </x-empty-state>
        @else
            <ul class="card divide-y divide-line">
                @foreach ($quotes as $quote)
                    <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm">
                        <span class="text-ink">{{ $quote->patient?->first_names }} {{ $quote->patient?->paternal_surname }}</span>
                        <span class="tabular-nums text-ink-2">Enviado el {{ $quote->sent_at->timezone(config('clinic.timezone'))->format('d/m/Y') }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    @endif

    @if ($tab === 'lista')
        <div class="flex flex-wrap items-end gap-3">
            <label class="text-sm text-ink-2">Mes
                <input type="month" wire:model.live="month" class="ml-2 rounded-md border border-line px-2 py-1 text-ink">
            </label>
            <p class="text-xs text-mute">Sin envío automático de correo ni WhatsApp. El canal queda registrado para cuando se active.</p>
        </div>
        @if ($list->isEmpty())
            <x-empty-state icon="ph-bell" title="No hay recalls este mes">
                Aparecen aquí los controles abiertos para el mes elegido. El job diario abre los vencidos; también se crean al registrar un control.
            </x-empty-state>
        @else
            <div class="card overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <caption class="sr-only">Lista mensual de recalls</caption>
                    <thead class="text-xs uppercase text-mute">
                        <tr>
                            <th scope="col" class="px-4 py-3">Paciente</th>
                            <th scope="col" class="px-4 py-3">Motivo</th>
                            <th scope="col" class="px-4 py-3">Estado</th>
                            <th scope="col" class="px-4 py-3">Intentos</th>
                            <th scope="col" class="px-4 py-3">Acción</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($list as $recall)
                            <tr class="border-t border-line">
                                <td class="px-4 py-3 text-ink">{{ $recall->patient?->first_names }} {{ $recall->patient?->paternal_surname }}</td>
                                <td class="px-4 py-3 text-ink-2">{{ $recall->reason->label() }}</td>
                                <td class="px-4 py-3 text-ink-2">{{ $recall->status->label() }}</td>
                                <td class="px-4 py-3 tabular-nums text-ink-2">{{ $recall->contact_attempt_count }}</td>
                                <td class="px-4 py-3">
                                    @if ($canManage)
                                        <div class="flex flex-wrap gap-2">
                                            <button type="button" class="btn-outline text-sm" wire:click="snoozeRecall({{ $recall->id }}, 1)">Posponer 1 mes</button>
                                            <button type="button" class="btn-outline text-sm" wire:click="logAttempt({{ $recall->id }}, 'phone', 'no_answer')">Sin respuesta</button>
                                            <button type="button" class="btn-outline text-sm" wire:click="logAttempt({{ $recall->id }}, 'whatsapp', 'scheduled')">Marcar agendado</button>
                                        </div>
                                    @else
                                        <span class="text-xs text-mute">Solo lectura</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endif

    @if ($tab === 'post_atencion')
        <x-empty-state icon="ph-heartbeat" title="Próximamente">
            El seguimiento después de cada atención llegará en una etapa posterior.
        </x-empty-state>
    @endif
</div>

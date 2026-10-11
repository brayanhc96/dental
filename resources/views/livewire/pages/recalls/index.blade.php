<?php

use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\ContactLog;
use App\Models\Patient;
use App\Models\Quote;
use App\Services\RecallSequence;
use App\Support\ClinicClock;
use App\Support\WhatsAppLink;
use Carbon\CarbonImmutable;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    /** Pestañas: por_contactar, reactivar, presupuestos, post_atencion. */
    public const TABS = [
        'por_contactar' => 'Por contactar',
        'reactivar' => 'Reactivar (6+ meses)',
        'presupuestos' => 'Presupuestos no aceptados',
        'post_atencion' => 'Post-atención',
    ];

    #[Url(as: 'tab', history: true)]
    public string $tab = 'por_contactar';

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('recalls.view'), 403);
        $this->tab = array_key_exists($this->tab, self::TABS) ? $this->tab : 'por_contactar';
    }

    public function selectTab(string $tab): void
    {
        if (array_key_exists($tab, self::TABS)) {
            $this->tab = $tab;
        }
    }

    /** Registra el clic en WhatsApp (la URL se abre en el navegador del usuario). */
    public function logContact(int $patientId, int $notice): void
    {
        abort_unless(auth()->user()?->can('recalls.manage'), 403);
        abort_unless($notice >= 1 && $notice <= 3, 422);

        ContactLog::query()->create([
            'patient_id' => $patientId,
            'user_id' => auth()->id(),
            'channel' => 'whatsapp',
            'template_key' => RecallSequence::TEMPLATE_PREFIX.$notice,
            'contacted_at' => now(),
        ]);
    }

    private function clinicMonths(): int
    {
        return (int) (Clinic::query()->find(auth()->user()->clinic_id)?->default_recall_months ?? 6);
    }

    private function message(Patient $patient, string $clinicName): string
    {
        $first = $patient->first_names;

        return "Hola {$first}, le escribimos de {$clinicName}. Ya le corresponde su control dental. ¿Le agendamos una cita?";
    }

    public function with(): array
    {
        $today = CarbonImmutable::parse(ClinicClock::today()->toDateString(), ClinicClock::timezone());
        $months = $this->clinicMonths();
        $clinic = Clinic::query()->find(auth()->user()->clinic_id);
        $clinicName = $clinic?->trade_name ?? 'la clínica';
        $canManage = auth()->user()?->can('recalls.manage') ?? false;

        $rows = collect();
        $quotes = collect();

        if ($this->tab === 'por_contactar' || $this->tab === 'reactivar') {
            $wanted = $this->tab === 'por_contactar' ? 'due' : 'exhausted';
            $rows = app(RecallSequence::class)->candidates($months, $today)
                ->where('status', $wanted)
                ->values()
                ->map(function (array $row) use ($clinicName) {
                    $url = WhatsAppLink::url($row['patient']->phone_e164, $this->message($row['patient'], $clinicName));

                    return $row + ['url' => $url];
                });
        }

        if ($this->tab === 'presupuestos') {
            $quotes = Quote::query()
                ->with('patient:id,first_names,paternal_surname,phone_e164')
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

        return [
            'tabs' => self::TABS,
            'rows' => $rows,
            'quotes' => $quotes,
            'canManage' => $canManage,
            'months' => $months,
            'metrics' => [
                'contacted' => $firstContacts->count(),
                'scheduled' => $scheduled,
            ],
            'clinicName' => $clinicName,
        ];
    }
}; ?>

<div class="space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-ink">Seguimiento</h1>
            <p class="text-sm text-mute">Recalls y control de pacientes. Avisos a los 0, 20 y 65 días del vencimiento ({{ $months }} meses desde la última visita).</p>
        </div>
    </header>

    <dl class="grid grid-cols-2 gap-3 lg:max-w-xl">
        <div class="card p-4"><dt class="text-xs text-mute">Contactados este mes</dt><dd class="text-2xl font-semibold tabular-nums text-ink">{{ $metrics['contacted'] }}</dd></div>
        <div class="card p-4"><dt class="text-xs text-mute">Agendaron tras contacto</dt><dd class="text-2xl font-semibold tabular-nums text-ink">{{ $metrics['scheduled'] }}</dd></div>
    </dl>

    <nav class="flex flex-wrap gap-2" role="tablist" aria-label="Secciones de seguimiento">
        @foreach ($tabs as $key => $label)
            <button type="button" role="tab" wire:click="selectTab('{{ $key }}')"
                aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                class="rounded-full border px-3 py-1.5 text-sm {{ $tab === $key ? 'border-accent bg-accent/10 text-ink' : 'border-line text-ink-2' }}">
                {{ $label }}
            </button>
        @endforeach
    </nav>

    @if ($tab === 'por_contactar' || $tab === 'reactivar')
        @if ($rows->isEmpty())
            <x-empty-state icon="ph-chat-circle-dots" title="Nada pendiente en esta lista">
                @if ($tab === 'por_contactar')
                    No hay pacientes con aviso vencido. Los pacientes aparecen aquí según su última visita.
                @else
                    Ningún paciente agotó la secuencia de avisos.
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
                            <th scope="col" class="px-4 py-3">Días</th>
                            <th scope="col" class="px-4 py-3">Avisos</th>
                            <th scope="col" class="px-4 py-3">Acción</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr class="border-t border-line">
                                <td class="px-4 py-3 text-ink">{{ $row['patient']->first_names }} {{ $row['patient']->paternal_surname }}</td>
                                <td class="px-4 py-3 tabular-nums text-ink-2">{{ $row['due_on']->format('d/m/Y') }}</td>
                                <td class="px-4 py-3 tabular-nums text-ink-2">{{ $row['days_overdue'] }}</td>
                                <td class="px-4 py-3 tabular-nums text-ink-2">{{ $row['notices_sent'] }} de 3</td>
                                <td class="px-4 py-3">
                                    @if ($row['url'] && $canManage)
                                        <a href="{{ $row['url'] }}" target="_blank" rel="noopener noreferrer"
                                            wire:click="logContact({{ $row['patient']->id }}, {{ $row['notice'] }})"
                                            class="btn-outline text-sm">WhatsApp (aviso {{ $row['notice'] }})</a>
                                    @elseif (! $row['url'])
                                        <span class="text-xs text-mute">Sin celular válido</span>
                                    @else
                                        <span class="text-xs text-mute">Sin permiso para contactar</span>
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
            <x-empty-state icon="ph-receipt" title="Sin presupuestos pendientes">
                Los presupuestos enviados y no aceptados aparecen aquí.
            </x-empty-state>
        @else
            <ul class="card divide-y divide-line">
                @foreach ($quotes as $quote)
                    <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm">
                        <span class="text-ink">{{ $quote->patient?->first_names }} {{ $quote->patient?->paternal_surname }}</span>
                        <span class="tabular-nums text-ink-2">Enviado {{ $quote->sent_at->timezone(config('clinic.timezone'))->format('d/m/Y') }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    @endif

    @if ($tab === 'post_atencion')
        <x-empty-state icon="ph-heartbeat" title="Próximamente">
            El seguimiento post-atención se activará en una etapa posterior. Por ahora use la lista de contactar.
        </x-empty-state>
    @endif
</div>

<?php

use App\Actions\Patients\ArchivePatient;
use App\Actions\Patients\UnarchivePatient;
use App\Enums\AppointmentStatus;
use App\Enums\PatientStatus;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\Patient;
use App\Models\PatientFile;
use App\Services\AuditLogger;
use App\Services\PatientBalance;
use App\Support\ClinicClock;
use App\Support\MoneyFormatter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    /** Pestañas de la ficha (orden fijo). Clave = valor en la URL (?tab=). */
    public const TABS = [
        'resumen' => 'Resumen',
        'datos' => 'Datos',
        'plan' => 'Plan y presupuesto',
        'administracion' => 'Administración',
        'galeria' => 'Galería',
        'timeline' => 'Timeline',
    ];

    #[Locked]
    public Patient $patient;

    #[Url(as: 'tab', history: true, except: 'resumen')]
    public string $tab = 'resumen';

    public function mount(Patient $patient, AuditLogger $audit): void
    {
        $this->authorize('view', $patient);
        $this->patient = $patient->load('medicalHistory');
        $this->tab = array_key_exists($this->tab, self::TABS) ? $this->tab : 'resumen';
        $audit->log('patients.viewed', $patient);
    }

    public function selectTab(string $tab): void
    {
        if (array_key_exists($tab, self::TABS)) {
            $this->tab = $tab;
        }
    }

    public function archive(ArchivePatient $action): void
    {
        abort_unless(auth()->user()?->can('archive', $this->patient), 403);
        $this->patient = $action->execute($this->patient)->load('medicalHistory');
    }

    public function unarchive(UnarchivePatient $action): void
    {
        abort_unless(auth()->user()?->can('archive', $this->patient), 403);
        $this->patient = $action->execute($this->patient)->load('medicalHistory');
    }

    public function with(): array
    {
        $user = auth()->user();
        $canClinical = $user?->can('clinical.view') ?? false;
        $data = [
            'canClinical' => $canClinical,
            'canPayments' => $user?->can('payments.view') ?? false,
            'canAudit' => $user?->can('audit.view') ?? false,
            'tabs' => self::TABS,
        ];

        if ($this->tab === 'resumen') {
            // PASO C: cita en atención más reciente (solo quien tiene historia clínica).
            $data['inChair'] = $canClinical
                ? Appointment::query()
                    ->visibleTo($user)
                    ->where('patient_id', $this->patient->id)
                    ->where('status', AppointmentStatus::InChair->value)
                    ->orderByDesc('starts_at')
                    ->first()
                : null;
            // Con clinical.view: alertas completas. Solo clinical.alerts.view: banner de riesgo sin detalle clínico.
            $data['alerts'] = $canClinical
                ? $this->patient->medicalAlerts($user)
                : ($user?->can('clinical.alerts.view') ? $this->patient->alertBanner() : []);
            $data['nextAppointment'] = Appointment::query()
                ->visibleTo($user)
                ->where('patient_id', $this->patient->id)
                ->whereIn('status', [AppointmentStatus::Scheduled, AppointmentStatus::Confirmed])
                ->where('starts_at', '>=', now())
                ->orderBy('starts_at')
                ->first();
            $data['lastAttention'] = Appointment::query()
                ->visibleTo($user)
                ->where('patient_id', $this->patient->id)
                ->where('status', AppointmentStatus::Completed)
                ->orderByDesc('starts_at')
                ->first();
            if ($data['canPayments']) {
                $balance = app(PatientBalance::class);
                $data['owed'] = MoneyFormatter::format($balance->owed($this->patient));
                $data['credit'] = MoneyFormatter::format($balance->credit($this->patient));
            }
        }

        if ($this->tab === 'timeline') {
            $data['timeline'] = app(\App\Services\PatientTimelineService::class)->for($this->patient, $user);
        }

        if ($this->tab === 'administracion') {
            $data['auditLogs'] = $data['canAudit']
                ? AuditLog::query()
                    ->with('user')
                    ->where('auditable_type', $this->patient->getMorphClass())
                    ->where('auditable_id', $this->patient->id)
                    ->latest('created_at')
                    ->paginate(10, ['*'], 'auditPage')
                : null;

            $data['statement'] = $data['canPayments'] ? $this->accountStatement() : null;
        }

        return $data;
    }

    /**
     * Estado de cuenta (Oleada 4): cargos = presupuestos aceptados; abonos = cobros vigentes.
     * Saldos con PatientBalance (la única fuente de saldo).
     *
     * @return array{owed: \App\Support\Money, credit: \App\Support\Money, charges: \Illuminate\Support\Collection, payments: \Illuminate\Support\Collection}
     */
    private function accountStatement(): array
    {
        $balance = app(\App\Services\PatientBalance::class);

        return [
            'owed' => $balance->owed($this->patient),
            'credit' => $balance->credit($this->patient),
            'charges' => \App\Models\Quote::query()
                ->where('patient_id', $this->patient->id)
                ->where('status', \App\Enums\QuoteStatus::Accepted->value)
                ->orderBy('accepted_at')
                ->get(),
            'payments' => \App\Models\Payment::query()
                ->where('patient_id', $this->patient->id)
                ->where('status', \App\Enums\PaymentStatus::Valid->value)
                ->orderByDesc('paid_at')
                ->limit(20)
                ->get(),
        ];
    }
}; ?>

<div>
    <x-page-header :title="$patient->full_name" :subtitle="$patient->clinical_record_number" :back="route('patients.index')">
        <x-slot:actions>
            @can('viewClinical', $patient)
                <a href="{{ route('patients.clinical', $patient) }}" wire:navigate class="btn-outline">Historia clínica</a>
                <a href="{{ route('patients.odontogram', $patient) }}" wire:navigate class="btn-outline">Odontograma</a>
                <a href="{{ route('patients.prescription.pdf', $patient) }}" class="btn-outline">Receta PDF</a>
                <a href="{{ route('patients.consent.pdf', $patient) }}" class="btn-outline">Consentimiento PDF</a>
                @php($activeChart = $patient->activeOdontogram())
                @if ($activeChart)
                    <a href="{{ route('patients.odontogram.minsa-pdf', ['patient' => $patient, 'odontogram' => $activeChart]) }}" class="btn-outline" data-testid="ficha-odontograma-pdf">Odontograma PDF</a>
                @endif
            @endcan
            @can('prescriptions.view')<a href="{{ route('patients.prescriptions', $patient) }}" wire:navigate class="btn-outline" data-testid="ficha-recetas">Recetas</a>@endcan
            @can('lab_orders.view')<a href="{{ route('lab-orders.index', ['paciente' => $patient->id]) }}" wire:navigate class="btn-outline" data-testid="ficha-laboratorio">Laboratorio</a>@endcan
            @canany(['patients_clinical.medical.read', 'patients_clinical.emergency.read'])<a href="{{ route('patients.medical-history', $patient) }}" wire:navigate class="btn-outline" data-testid="ficha-antecedentes">Antecedentes</a>@endcanany
            @can('periodontogram.read')<a href="{{ route('patients.periodontogram', $patient) }}" wire:navigate class="btn-outline" data-testid="ficha-periodontograma">Periodontograma</a>@endcan
            @can('orthodontics.cases.read')<a href="{{ route('patients.orthodontics', $patient) }}" wire:navigate class="btn-outline" data-testid="ficha-ortodoncia">Ortodoncia</a>@endcan
        </x-slot:actions>
    </x-page-header>

    <div class="mb-4"><x-badge-status :status="$patient->status" /></div>

    {{-- Pestañas: role=tablist con foco por flechas (manual: Enter o espacio activa). Desplazables en móvil. --}}
    <div role="tablist" aria-label="Secciones de la ficha"
         x-on:keydown.right.prevent="($event.target.nextElementSibling ?? $el.firstElementChild).focus()"
         x-on:keydown.left.prevent="($event.target.previousElementSibling ?? $el.lastElementChild).focus()"
         class="-mx-4 mb-5 flex gap-1 overflow-x-auto border-b border-line px-4 xs:mx-0 xs:px-0">
        @foreach ($tabs as $key => $label)
            <button type="button" role="tab" id="tab-{{ $key }}" aria-controls="panel-{{ $key }}"
                    aria-selected="{{ $tab === $key ? 'true' : 'false' }}" tabindex="{{ $tab === $key ? 0 : -1 }}"
                    wire:click="selectTab('{{ $key }}')"
                    @class(['shrink-0 whitespace-nowrap border-b-2 px-3 py-2.5 text-sm font-semibold transition-colors',
                            'border-accent text-ink' => $tab === $key,
                            'border-transparent text-mute hover:text-ink' => $tab !== $key])>
                {{ $label }}
            </button>
        @endforeach
    </div>

    {{-- Resumen --}}
    @if ($tab === 'resumen')
        <div role="tabpanel" id="panel-resumen" aria-labelledby="tab-resumen" tabindex="0" class="grid gap-4 nav:grid-cols-2">
            <section class="card p-5 nav:col-span-2" aria-labelledby="alerts-title">
                <h2 id="alerts-title" class="mb-3 text-sm font-semibold uppercase tracking-wide text-mute">Alertas médicas</h2>
                @if (! $canClinical)
                    <p class="mb-2 text-sm text-mute">No tienes permiso para ver la anamnesis completa. Este banner solo muestra riesgos: alergias, anticoagulantes, embarazo y tres enfermedades de riesgo.</p>
                @endif
                @if ($alerts === [])
                    <p class="text-sm text-ink-2">Sin alertas registradas.</p>
                @else
                    <ul class="list-disc space-y-1 pl-5 text-sm text-ink" role="status">
                        @foreach ($alerts as $alert)
                            <li>{{ $alert }}</li>
                        @endforeach
                    </ul>
                @endif
            </section>
            @can('medical_reference.read')<livewire:medical-reference.patient-flags :patient-id="$patient->id" :key="'mref-'.$patient->id" />@endcan
            @can('patient_relationships.read')<livewire:patients.relationships-card :patient-id="$patient->id" :key="'prel-'.$patient->id" />@endcan
            @can('patient_segments.read')<livewire:patients.segments-card :patient-id="$patient->id" :key="'pseg-'.$patient->id" />@endcan

            <section class="card p-5" aria-labelledby="visits-title">
                <h2 id="visits-title" class="mb-3 text-sm font-semibold uppercase tracking-wide text-mute">Citas</h2>
                <dl class="space-y-3 text-sm">
                    <div>
                        <dt class="text-mute">Próxima cita</dt>
                        <dd class="text-ink">
                            @if ($nextAppointment)
                                {{ \App\Support\ClinicClock::toLocal($nextAppointment->starts_at)->format('d/m/Y H:i') }}
                                @if ($nextAppointment->dentist) · {{ $nextAppointment->dentist->name }} @endif
                            @else
                                <span class="text-mute">Sin cita programada.</span>
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt class="text-mute">Última atención</dt>
                        <dd class="text-ink">
                            @if ($lastAttention)
                                {{ \App\Support\ClinicClock::toLocal($lastAttention->starts_at)->format('d/m/Y') }}
                            @elseif ($patient->last_visit_on)
                                {{ $patient->last_visit_on->format('d/m/Y') }}
                            @else
                                <span class="text-mute">Aún no hay atenciones registradas.</span>
                            @endif
                        </dd>
                    </div>
                </dl>
            </section>

            <section class="card p-5" aria-labelledby="balance-title">
                <h2 id="balance-title" class="mb-3 text-sm font-semibold uppercase tracking-wide text-mute">Saldo</h2>
                @if ($canPayments)
                    <dl class="space-y-2 text-sm">
                        <div class="flex justify-between gap-4"><dt class="text-mute">Pendiente</dt><dd class="tabular-nums text-ink">{{ $owed }}</dd></div>
                        <div class="flex justify-between gap-4"><dt class="text-mute">A favor</dt><dd class="tabular-nums text-ink">{{ $credit }}</dd></div>
                    </dl>
                @else
                    <p class="text-sm text-mute">Sin permiso para ver cobros.</p>
                @endif
            </section>

            <section class="card p-5" aria-labelledby="clinical-title">
                <h2 id="clinical-title" class="mb-3 text-sm font-semibold uppercase tracking-wide text-mute">Clínico</h2>
                @if ($canClinical)
                    @if ($inChair)
                        <p class="mb-3 text-sm text-ink-2">Cita en atención: {{ \App\Support\ClinicClock::toLocal($inChair->starts_at)->format('d/m H:i') }}</p>
                        <a href="{{ route('appointments.attend', $inChair) }}" wire:navigate class="btn-primary mb-3">Registrar atención</a>
                    @else
                        <p class="mb-3 text-sm text-mute">No hay cita en atención en este momento.</p>
                    @endif
                    <div class="flex flex-wrap gap-2">
                        <a href="{{ route('patients.clinical', $patient) }}" wire:navigate class="btn-outline">Historia clínica</a>
                        <a href="{{ route('patients.odontogram', $patient) }}" wire:navigate class="btn-outline">Odontograma</a>
                    </div>
                @else
                    <p class="text-sm text-mute">Sin acceso a la historia clínica.</p>
                @endif
            </section>

            <section class="card p-5 nav:col-span-2" aria-labelledby="quick-title">
                <h2 id="quick-title" class="mb-3 text-sm font-semibold uppercase tracking-wide text-mute">Acciones rápidas</h2>
                <div class="flex flex-wrap gap-2">
                    @can('appointments.manage')
                        <a href="{{ route('appointments.index') }}" wire:navigate class="btn-outline">Agendar</a>
                    @endcan
                    @can('registerPayment', $patient)
                        <a href="{{ route('patients.payment', $patient) }}" wire:navigate class="btn-outline">Cobrar</a>
                    @endcan
                    @can('update', $patient)
                        <a href="{{ route('patients.edit', $patient) }}" wire:navigate class="btn-outline">Editar datos</a>
                    @endcan
                </div>
            </section>
        </div>
    @endif

    {{-- Datos --}}
    @if ($tab === 'datos')
        <div role="tabpanel" id="panel-datos" aria-labelledby="tab-datos" tabindex="0" class="card p-5">
            <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-mute">Datos personales</h2>
            <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                <div><dt class="text-mute">Documento</dt><dd class="text-ink">{{ $patient->document_type->label() }} {{ $patient->document_number }}</dd></div>
                <div><dt class="text-mute">Nombre completo</dt><dd class="text-ink">{{ $patient->full_name }}</dd></div>
                <div><dt class="text-mute">Apodo</dt><dd class="text-ink">{{ $patient->preferred_name ?: '—' }}</dd></div>
                <div><dt class="text-mute">Nacimiento</dt><dd class="text-ink">{{ $patient->birth_date?->format('d/m/Y') ?? '—' }} @if ($patient->age !== null) ({{ $patient->age }} años) @endif</dd></div>
                <div><dt class="text-mute">Sexo</dt><dd class="text-ink">{{ $patient->sex?->label() ?? '—' }}</dd></div>
                <div><dt class="text-mute">Celular</dt><dd class="text-ink">{{ $patient->phone_e164 ?: '—' }}</dd></div>
                <div><dt class="text-mute">Correo</dt><dd class="break-all text-ink">{{ $patient->email ?: '—' }}</dd></div>
                <div><dt class="text-mute">Dirección</dt><dd class="text-ink">{{ $patient->address ?: '—' }}</dd></div>
                <div><dt class="text-mute">Distrito</dt><dd class="text-ink">{{ $patient->district ?: '—' }}</dd></div>
                <div><dt class="text-mute">Ubigeo</dt><dd class="text-ink">{{ $patient->ubigeo ?: '—' }}</dd></div>
                <div><dt class="text-mute">Ocupación</dt><dd class="text-ink">{{ $patient->occupation ?: '—' }}</dd></div>
                @if ($patient->guardian_name)
                    <div><dt class="text-mute">Apoderado</dt><dd class="text-ink">{{ $patient->guardian_name }}</dd></div>
                @endif
            </dl>
            @can('update', $patient)
                <div class="mt-5">
                    <a href="{{ route('patients.edit', $patient) }}" wire:navigate class="btn-outline">Editar datos</a>
                </div>
            @endcan
        </div>
        @can('notifications.preferences.read')<livewire:notifications.patient-preferences :patient="$patient" :key="'notif-prefs-'.$patient->id" />@endcan
    @endif

    {{-- Plan y presupuesto (Oleada 3b): panel propio; el odontograma no participa. --}}
    @if ($tab === 'plan')
        <div role="tabpanel" id="panel-plan" aria-labelledby="tab-plan" tabindex="0">
            @can('plans.view')
                <livewire:patients.plan-panel :patient-id="$patient->id" :key="'plan-'.$patient->id" />
            @else
                <p class="card p-5 text-sm text-mute">No tienes permiso para ver planes ni presupuestos.</p>
            @endcan
        </div>
    @endif

    {{-- Administración --}}
    @if ($tab === 'administracion')
        <div role="tabpanel" id="panel-administracion" aria-labelledby="tab-administracion" tabindex="0" class="grid gap-4 nav:grid-cols-2">
            @if ($statement)
                <section class="card p-5 nav:col-span-2" aria-labelledby="statement-title">
                    <h2 id="statement-title" class="mb-3 text-sm font-semibold uppercase tracking-wide text-mute">Estado de cuenta</h2>
                    <dl class="grid gap-3 sm:grid-cols-2 nav:grid-cols-4 text-sm">
                        <div class="rounded-lg border border-line p-3"><dt class="text-mute">Saldo pendiente</dt><dd class="text-lg font-bold tabular-nums text-ink">{{ \App\Support\MoneyFormatter::format($statement['owed']) }}</dd></div>
                        <div class="rounded-lg border border-line p-3"><dt class="text-mute">A favor</dt><dd class="text-lg font-bold tabular-nums text-ink">{{ \App\Support\MoneyFormatter::format($statement['credit']) }}</dd></div>
                        <div class="rounded-lg border border-line p-3"><dt class="text-mute">Presupuestos aceptados</dt><dd class="text-lg font-bold tabular-nums text-ink">{{ $statement['charges']->count() }}</dd></div>
                        <div class="rounded-lg border border-line p-3"><dt class="text-mute">Cobros vigentes</dt><dd class="text-lg font-bold tabular-nums text-ink">{{ $statement['payments']->count() }}</dd></div>
                    </dl>

                    <h3 class="mt-5 text-sm font-semibold text-ink">Cargos (presupuestos aceptados)</h3>
                    @if ($statement['charges']->isEmpty())
                        <p class="mt-2 text-sm text-mute">No hay presupuestos aceptados.</p>
                    @else
                        <div class="mt-2 overflow-x-auto">
                            <table class="w-full min-w-[480px] text-left text-sm">
                                <thead class="text-xs uppercase tracking-wide text-mute">
                                    <tr>
                                        <th scope="col" class="px-3 py-2 font-medium">Presupuesto</th>
                                        <th scope="col" class="px-3 py-2 text-right font-medium">Total</th>
                                        <th scope="col" class="px-3 py-2 text-right font-medium">Abonado</th>
                                        <th scope="col" class="px-3 py-2 text-right font-medium">Saldo</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($statement['charges'] as $charge)
                                        <tr class="border-t border-line">
                                            <td class="px-3 py-2">{{ $charge->number }} v{{ $charge->version }}</td>
                                            <td class="px-3 py-2 text-right tabular-nums">{{ \App\Support\MoneyFormatter::format($charge->total) }}</td>
                                            <td class="px-3 py-2 text-right tabular-nums">{{ \App\Support\MoneyFormatter::format($charge->paid_total) }}</td>
                                            <td class="px-3 py-2 text-right tabular-nums">{{ \App\Support\MoneyFormatter::format($charge->balanceDue()) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif

                    <h3 class="mt-5 text-sm font-semibold text-ink">Abonos recientes</h3>
                    @if ($statement['payments']->isEmpty())
                        <p class="mt-2 text-sm text-mute">Aún no hay cobros vigentes.</p>
                    @else
                        <ul class="mt-2 divide-y divide-line text-sm">
                            @foreach ($statement['payments'] as $payment)
                                <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                                    <span>{{ \App\Support\ClinicClock::toLocal($payment->paid_at)->format('d/m/Y') }} · {{ $payment->method->label() }} · {{ $payment->number }}</span>
                                    <span class="tabular-nums">{{ \App\Support\MoneyFormatter::format($payment->amount) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endif

            <section class="card p-5" aria-labelledby="status-title">
                <h2 id="status-title" class="mb-3 text-sm font-semibold uppercase tracking-wide text-mute">Estado</h2>
                <p class="text-sm text-ink">{{ $patient->status->label() }}@if ($patient->archived_at) · archivado el {{ \App\Support\ClinicClock::toLocal($patient->archived_at)->format('d/m/Y') }}@endif</p>
                @can('archive', $patient)
                    <div class="mt-4">
                        @if ($patient->status === \App\Enums\PatientStatus::Archived)
                            <button type="button" wire:click="unarchive" wire:confirm="¿Reactivar este paciente?" class="btn-outline">Reactivar paciente</button>
                        @else
                            <button type="button" wire:click="archive" wire:confirm="¿Archivar este paciente? Podrás reactivarlo después." class="btn-outline">Archivar paciente</button>
                        @endif
                    </div>
                @else
                    <p class="mt-3 text-sm text-mute">Sin permiso para archivar pacientes.</p>
                @endcan
            </section>

            <section class="card p-5" aria-labelledby="history-title">
                <h2 id="history-title" class="mb-3 text-sm font-semibold uppercase tracking-wide text-mute">Antecedentes</h2>
                @if ($canClinical)
                    @php($history = $patient->medicalHistory)
                    <dl class="space-y-2 text-sm">
                        <div><dt class="text-mute">Alergias</dt><dd class="text-ink">{{ $history?->has_allergies ? ($history->allergies ?: 'Sí') : 'No registradas' }}</dd></div>
                        <div><dt class="text-mute">Condiciones</dt><dd class="flex flex-wrap gap-1 pt-1">
                            @forelse ($history?->conditions ?? [] as $condition)
                                <span class="rounded-full border border-line px-2 py-0.5 text-xs text-ink-2">{{ $condition === 'other' ? ($history->conditions_other ?: 'Otra') : $condition }}</span>
                            @empty
                                <span class="text-mute">Ninguna registrada</span>
                            @endforelse
                        </dd></div>
                    </dl>
                @else
                    <p class="text-sm text-mute">Sin acceso a antecedentes clínicos.</p>
                @endif
            </section>

            <section class="card p-5 nav:col-span-2" aria-labelledby="audit-title">
                <h2 id="audit-title" class="mb-3 text-sm font-semibold uppercase tracking-wide text-mute">Actividad reciente</h2>
                @if (! $canAudit)
                    <p class="text-sm text-mute">Solo administración ve el registro de actividad.</p>
                @elseif ($auditLogs->isEmpty())
                    <p class="text-sm text-mute">Todavía no hay actividad registrada para este paciente.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[480px] text-left text-sm">
                            <thead class="text-xs uppercase tracking-wide text-mute">
                                <tr>
                                    <th scope="col" class="px-3 py-2 font-medium">Cuándo</th>
                                    <th scope="col" class="px-3 py-2 font-medium">Quién</th>
                                    <th scope="col" class="px-3 py-2 font-medium">Acción</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($auditLogs as $log)
                                    <tr class="border-t border-line">
                                        <td class="px-3 py-2 tabular-nums">{{ \App\Support\ClinicClock::toLocal($log->created_at)->format('d/m/Y H:i') }}</td>
                                        <td class="px-3 py-2">{{ $log->user?->name ?? 'Sistema' }}</td>
                                        <td class="px-3 py-2">{{ $log->action }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-3">{{ $auditLogs->onEachSide(1)->links() }}</div>
                @endif
            </section>
        </div>
    @endif

    {{-- Galería (Oleada 7): subida y listado en componente propio; descarga con permiso clínico. --}}
    @if ($tab === 'galeria')
        <div role="tabpanel" id="panel-galeria" aria-labelledby="tab-galeria" tabindex="0">
            @if ($canClinical)
                <livewire:patients.gallery :patient-id="$patient->id" :key="'gallery-'.$patient->id" />
            @else
                <p class="card p-5 text-sm text-mute">Las fotos y radiografías son parte de la historia clínica. No tienes permiso para verlas.</p>
            @endif
        </div>
    @endif
    {{-- Timeline (Oleada 7): eventos con metadatos, sin cuerpos de notas ni contenido de archivos. --}}
    @if ($tab === 'timeline')
        <div role="tabpanel" id="panel-timeline" aria-labelledby="tab-timeline" tabindex="0" class="card p-5">
            <h2 class="mb-4 text-sm font-semibold uppercase tracking-wide text-mute">Línea de tiempo</h2>
            @if (empty($timeline))
                <x-empty-state icon="ph-clock-counter-clockwise" title="Todavía no hay actividad">
                    Las citas, cobros, notas firmadas, archivos y presupuestos del paciente aparecerán aquí en orden de fecha.
                </x-empty-state>
            @else
                <ol class="relative ml-2 space-y-4 border-l border-line pl-5">
                    @foreach ($timeline as $event)
                        <li>
                            <span class="absolute -left-[5px] mt-1.5 size-2.5 rounded-full bg-accent" aria-hidden="true"></span>
                            <p class="text-sm font-semibold text-ink">{{ $event['label'] }}</p>
                            <p class="text-xs text-mute tabular-nums">{{ $event['at']->format('d/m/Y H:i') }}@if ($event['detail']) · {{ $event['detail'] }}@endif</p>
                        </li>
                    @endforeach
                </ol>
            @endif
        </div>
    @endif
</div>

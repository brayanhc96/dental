<?php

use App\Enums\ArcoRequestStatus;
use App\Enums\ArcoRequestType;
use App\Enums\DataBreachStatus;
use App\Enums\DocumentKind;
use App\Models\ArcoErasureLog;
use App\Models\ArcoRequest;
use App\Models\DataBreach;
use App\Models\DocumentTemplate;
use App\Models\Patient;
use App\Models\PrivacyConsent;
use App\Models\RetentionPolicy;
use App\Services\DataProtectionService;
use App\Support\ClinicClock;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

/*
 * Protección de datos personales (Ley 29733 / ARCO). Réplica de DentalPin `gdpr`, que solo tiene API:
 * una pestaña por grupo de endpoints (solicitudes, consentimientos, retención, supresión, incidentes),
 * visibles según los permisos gdpr.*. El paciente elegido arriba sirve a solicitudes, consentimientos,
 * supresión y exportación.
 */
new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    public const TABS = [
        'solicitudes' => ['Solicitudes ARCO', 'gdpr.requests.read'],
        'consentimientos' => ['Consentimientos', 'gdpr.consents.read'],
        'retencion' => ['Retención', 'gdpr.retention.read'],
        'supresion' => ['Supresión', 'gdpr.audit.read|gdpr.requests.write'],
        'incidentes' => ['Incidentes', 'gdpr.breaches.read'],
    ];

    #[Url(as: 'pestana', history: true)]
    public string $tab = 'solicitudes';

    #[Url(as: 'paciente', history: true)]
    public ?int $patientId = null;

    public string $patientSearch = '';

    // Solicitudes
    #[Url(as: 'estado')]
    public string $filterStatus = '';

    #[Url(as: 'tipo')]
    public string $filterType = '';

    public bool $showRequestForm = false;

    /** @var array<string, string> */
    public array $reqForm = ['requester_name' => '', 'requester_email' => '', 'request_type' => 'access', 'notes' => ''];

    public ?int $editingNotesId = null;

    public string $editNotes = '';

    // Consentimientos
    /** @var array<string, string> */
    public array $consentForm = ['purpose' => 'email', 'granted' => '1', 'provided_text' => '', 'document_template_id' => ''];

    // Retención
    /** @var array<string, string> */
    public array $policyForm = ['data_category' => '', 'retention_years' => '', 'legal_hold_until' => ''];

    public ?int $editingPolicyId = null;

    /** @var array<string, string> */
    public array $policyEdit = ['retention_years' => '', 'legal_hold_until' => ''];

    // Supresión
    /** @var list<string> */
    public array $erasureCategories = [];

    public string $erasureRationale = '';

    public string $erasureRequestId = '';

    // Incidentes
    #[Url(as: 'incidente')]
    public string $filterBreach = '';

    public bool $showBreachForm = false;

    /** @var array<string, string> */
    public array $breachForm = ['occurred_at' => '', 'description' => '', 'data_involved' => '', 'affected_people' => ''];

    public function mount(): void
    {
        $tabs = $this->allowedTabs();
        abort_if($tabs === [], 403);

        if (! in_array($this->tab, $tabs, true)) {
            $this->tab = $tabs[0];
        }

        if ($this->patientId !== null && Patient::query()->find($this->patientId) === null) {
            $this->patientId = null;
        }
    }

    /** @return list<string> */
    private function allowedTabs(): array
    {
        $user = auth()->user();

        return array_values(array_filter(array_keys(self::TABS), fn (string $key) => $user !== null && $user->canAny(explode('|', self::TABS[$key][1]))));
    }

    private function need(string $permission): void
    {
        abort_unless(auth()->user()?->can($permission), 403);
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, $this->allowedTabs(), true) ? $tab : $this->tab;
        $this->resetErrorBag();
    }

    public function updatedFilterStatus(): void
    {
        $this->resetPage('solicitudes');
    }

    public function updatedFilterType(): void
    {
        $this->resetPage('solicitudes');
    }

    public function updatedFilterBreach(): void
    {
        $this->resetPage('incidentes');
    }

    public function pickPatient(int $id): void
    {
        $this->patientId = Patient::query()->findOrFail($id)->id;
        $this->patientSearch = '';
        $this->erasureRequestId = '';
        $this->resetPage('consentimientos');
        $this->resetPage('solicitudes');
    }

    public function clearPatient(): void
    {
        $this->patientId = null;
        $this->erasureRequestId = '';
        $this->resetPage('consentimientos');
        $this->resetPage('solicitudes');
    }

    // ── Solicitudes ──────────────────────────────────────────────

    public function openRequestForm(): void
    {
        $this->need('gdpr.requests.write');
        $patient = $this->patientId !== null ? Patient::query()->find($this->patientId) : null;
        $this->reqForm = [
            'requester_name' => $patient?->full_name ?? '',
            'requester_email' => (string) ($patient?->email ?? ''),
            'request_type' => 'access',
            'notes' => '',
        ];
        $this->resetErrorBag();
        $this->showRequestForm = true;
    }

    public function saveRequest(DataProtectionService $service): void
    {
        $this->need('gdpr.requests.write');

        try {
            $service->createRequest($this->reqForm + ['patient_id' => $this->patientId], auth()->id());
        } catch (ValidationException $e) {
            $this->setErrorBag(collect($e->errors())->mapWithKeys(fn (array $m, string $k) => ['reqForm.'.$k => $m])->all());

            return;
        }

        $this->showRequestForm = false;
        session()->flash('status', 'Solicitud registrada.');
    }

    public function setRequestStatus(int $id, string $status, DataProtectionService $service): void
    {
        $this->need('gdpr.requests.write');
        $service->updateRequest(ArcoRequest::query()->findOrFail($id), ['status' => $status], auth()->id());
        session()->flash('status', 'Estado actualizado.');
    }

    public function editRequestNotes(int $id): void
    {
        $this->need('gdpr.requests.write');
        $this->editingNotesId = $id;
        $this->editNotes = (string) ArcoRequest::query()->findOrFail($id)->notes;
    }

    public function saveRequestNotes(DataProtectionService $service): void
    {
        $this->need('gdpr.requests.write');

        if ($this->editingNotesId === null) {
            return;
        }

        try {
            $service->updateRequest(ArcoRequest::query()->findOrFail($this->editingNotesId), ['notes' => $this->editNotes], auth()->id());
        } catch (ValidationException $e) {
            $this->setErrorBag(['editNotes' => $e->errors()['notes'] ?? ['Notas no válidas.']]);

            return;
        }

        $this->editingNotesId = null;
    }

    // ── Consentimientos ──────────────────────────────────────────

    public function saveConsent(DataProtectionService $service): void
    {
        $this->need('gdpr.consents.write');

        try {
            $service->recordConsent([
                'patient_id' => $this->patientId,
                'purpose' => $this->consentForm['purpose'],
                'granted' => $this->consentForm['granted'] === '1',
                'provided_text' => $this->consentForm['provided_text'],
                'document_template_id' => $this->consentForm['document_template_id'] !== '' ? (int) $this->consentForm['document_template_id'] : null,
            ], auth()->id());
        } catch (ValidationException $e) {
            $this->setErrorBag(collect($e->errors())->mapWithKeys(fn (array $m, string $k) => ['consentForm.'.$k => $m])->all());

            return;
        }

        $this->consentForm['provided_text'] = '';
        session()->flash('status', $this->consentForm['granted'] === '1' ? 'Consentimiento registrado.' : 'Retiro del consentimiento registrado.');
    }

    // ── Retención ────────────────────────────────────────────────

    public function savePolicy(DataProtectionService $service): void
    {
        $this->need('gdpr.retention.write');

        try {
            $service->createPolicy($this->policyForm);
        } catch (ValidationException $e) {
            $this->setErrorBag(collect($e->errors())->mapWithKeys(fn (array $m, string $k) => ['policyForm.'.$k => $m])->all());

            return;
        }

        $this->policyForm = ['data_category' => '', 'retention_years' => '', 'legal_hold_until' => ''];
        session()->flash('status', 'Política creada.');
    }

    public function editPolicy(int $id): void
    {
        $this->need('gdpr.retention.write');
        $policy = RetentionPolicy::query()->where('is_active', true)->findOrFail($id);
        $this->editingPolicyId = $policy->id;
        $this->policyEdit = ['retention_years' => (string) $policy->retention_years, 'legal_hold_until' => $policy->legal_hold_until?->format('Y-m-d') ?? ''];
        $this->resetErrorBag();
    }

    public function updatePolicy(DataProtectionService $service): void
    {
        $this->need('gdpr.retention.write');

        if ($this->editingPolicyId === null) {
            return;
        }

        try {
            $service->updatePolicy(RetentionPolicy::query()->findOrFail($this->editingPolicyId), $this->policyEdit);
        } catch (ValidationException $e) {
            $this->setErrorBag(collect($e->errors())->mapWithKeys(fn (array $m, string $k) => ['policyEdit.'.$k => $m])->all());

            return;
        }

        $this->editingPolicyId = null;
        session()->flash('status', 'Política actualizada.');
    }

    public function deactivatePolicy(int $id, DataProtectionService $service): void
    {
        $this->need('gdpr.retention.write');
        $service->updatePolicy(RetentionPolicy::query()->findOrFail($id), ['is_active' => false]);
        session()->flash('status', 'Política desactivada.');
    }

    public function deletePolicy(int $id, DataProtectionService $service): void
    {
        $this->need('gdpr.retention.write');
        $service->deletePolicy(RetentionPolicy::query()->findOrFail($id));
        session()->flash('status', 'Política eliminada.');
    }

    // ── Supresión ────────────────────────────────────────────────

    public function runErasure(DataProtectionService $service): void
    {
        $this->need('gdpr.requests.write');

        try {
            $result = $service->executeErasure([
                'patient_id' => $this->patientId,
                'categories' => $this->erasureCategories,
                'rationale' => $this->erasureRationale,
                'request_id' => $this->erasureRequestId !== '' ? (int) $this->erasureRequestId : null,
            ], auth()->id());
        } catch (ValidationException $e) {
            $this->setErrorBag(collect($e->errors())->mapWithKeys(fn (array $m, string $k) => ['erasure.'.explode('.', $k)[0] => $m])->all());

            return;
        }

        if ($result === null) {
            session()->flash('error', 'Paciente no encontrado.');

            return;
        }

        $labels = fn (array $cats) => collect($cats)->map(fn (string $c) => DataProtectionService::ERASURE_LABELS[$c] ?? $c)->implode(', ');
        $msg = $result['erased'] === [] ? 'No se suprimió ningún dato.' : 'Suprimido: '.$labels($result['erased']).'.';
        if ($result['retained'] !== []) {
            $msg .= ' Conservado por política de retención: '.$labels($result['retained']).'.';
        }

        $this->erasureCategories = [];
        $this->erasureRationale = '';
        $this->erasureRequestId = '';
        session()->flash('status', $msg);
    }

    // ── Incidentes ───────────────────────────────────────────────

    public function saveBreach(DataProtectionService $service): void
    {
        $this->need('gdpr.breaches.write');

        try {
            $service->createBreach([
                'occurred_at' => $this->breachForm['occurred_at'],
                'description' => $this->breachForm['description'],
                'data_involved' => array_values(array_filter(array_map('trim', explode(',', $this->breachForm['data_involved'])), 'strlen')),
                'affected_people' => $this->breachForm['affected_people'],
            ], auth()->id());
        } catch (ValidationException $e) {
            $this->setErrorBag(collect($e->errors())->mapWithKeys(fn (array $m, string $k) => ['breachForm.'.explode('.', $k)[0] => $m])->all());

            return;
        }

        $this->breachForm = ['occurred_at' => '', 'description' => '', 'data_involved' => '', 'affected_people' => ''];
        $this->showBreachForm = false;
        session()->flash('status', 'Incidente registrado.');
    }

    public function setBreachStatus(int $id, string $status, DataProtectionService $service): void
    {
        $this->need('gdpr.breaches.write');
        $service->updateBreach(DataBreach::query()->findOrFail($id), ['status' => $status]);
        session()->flash('status', 'Estado del incidente actualizado.');
    }

    public function with(DataProtectionService $service): array
    {
        $user = auth()->user();

        // `tab` llega del navegador: se vuelve a comprobar el permiso en cada render.
        $allowed = $this->allowedTabs();
        abort_if($allowed === [], 403);
        if (! in_array($this->tab, $allowed, true)) {
            $this->tab = $allowed[0];
        }

        $patient = $this->patientId !== null ? Patient::query()->find($this->patientId) : null;
        $term = trim($this->patientSearch);
        $data = [
            'tabs' => collect(self::TABS)->only($this->allowedTabs())->map(fn (array $t) => $t[0])->all(),
            'patient' => $patient,
            'patientResults' => mb_strlen($term) >= 2 ? Patient::query()->search($term)->orderBy('paternal_surname')->orderBy('first_names')->limit(8)->get(['id', 'first_names', 'paternal_surname', 'maternal_surname', 'clinical_record_number']) : collect(),
            'can' => [
                'requestsWrite' => (bool) $user?->can('gdpr.requests.write'),
                'requestsRead' => (bool) $user?->can('gdpr.requests.read'),
                'consentsWrite' => (bool) $user?->can('gdpr.consents.write'),
                'retentionWrite' => (bool) $user?->can('gdpr.retention.write'),
                'auditRead' => (bool) $user?->can('gdpr.audit.read'),
                'breachesWrite' => (bool) $user?->can('gdpr.breaches.write'),
            ],
            'now' => ClinicClock::now(),
        ];

        if ($this->tab === 'solicitudes') {
            $base = ArcoRequest::query();
            $data['statusCounts'] = (clone $base)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
            $data['overdueCount'] = (clone $base)->whereIn('status', [ArcoRequestStatus::Received->value, ArcoRequestStatus::InProgress->value])->where('deadline_at', '<', now())->count();
            $data['requests'] = $base->with('patient:id,first_names,paternal_surname,maternal_surname,clinical_record_number')
                ->when($this->filterStatus !== '', fn ($q) => $q->where('status', $this->filterStatus))
                ->when($this->filterType !== '', fn ($q) => $q->where('request_type', $this->filterType))
                ->when($patient !== null, fn ($q) => $q->where('patient_id', $patient->id))
                ->orderByDesc('received_at')->orderByDesc('id')
                ->paginate(20, pageName: 'solicitudes');
        }

        if ($this->tab === 'consentimientos') {
            $data['current'] = $patient !== null ? $service->currentConsents($patient) : collect();
            $data['consents'] = PrivacyConsent::query()->with(['patient:id,first_names,paternal_surname,maternal_surname', 'recorder:id,name'])
                ->when($patient !== null, fn ($q) => $q->where('patient_id', $patient->id))
                ->orderByDesc('id')->paginate(20, pageName: 'consentimientos');
            $data['templates'] = DocumentTemplate::query()->where('kind', DocumentKind::Consent->value)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'version']);
        }

        if ($this->tab === 'retencion') {
            $data['policies'] = $service->activePolicies();
        }

        if ($this->tab === 'supresion') {
            $data['policies'] = $service->activePolicies()->keyBy('data_category');
            $data['erasureRequests'] = $patient !== null
                ? ArcoRequest::query()->where('patient_id', $patient->id)->orderByDesc('received_at')->get()
                : collect();
            $data['logs'] = $data['can']['auditRead']
                ? ArcoErasureLog::query()->with(['patient:id,first_names,paternal_surname,maternal_surname', 'executor:id,name'])->orderByDesc('executed_at')->orderByDesc('id')->paginate(20, pageName: 'supresiones')
                : null;
        }

        if ($this->tab === 'incidentes') {
            $data['breaches'] = DataBreach::query()
                ->when($this->filterBreach !== '', fn ($q) => $q->where('status', $this->filterBreach))
                ->orderByDesc('occurred_at')->orderByDesc('id')->paginate(20, pageName: 'incidentes');
        }

        return $data;
    }
}; ?>

<div>
    <x-page-header title="Protección de datos" subtitle="Ley 29733: solicitudes ARCO, consentimientos, conservación y supresión de datos personales, e incidentes de seguridad." />

    @if (session('status'))
        <p class="mb-4 rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink" role="status" data-testid="dp-status">{{ session('status') }}</p>
    @endif
    @if (session('error'))
        <p class="mb-4 rounded-lg border border-danger bg-danger-50 px-4 py-3 text-sm text-danger" role="alert">{{ session('error') }}</p>
    @endif

    <div class="mb-4 flex flex-wrap gap-1" role="tablist" aria-label="Secciones">
        @foreach ($tabs as $key => $label)
            <button type="button" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" wire:click="setTab('{{ $key }}')" data-testid="dp-tab-{{ $key }}"
                    @class(['rounded-full border px-3 py-1 text-xs font-medium', 'border-accent bg-accent text-white' => $tab === $key, 'border-line bg-card text-ink hover:bg-accent-50' => $tab !== $key])>
                {{ $label }}
            </button>
        @endforeach
    </div>

    {{-- Paciente (contexto para solicitudes, consentimientos, supresión y exportación) --}}
    @if (in_array($tab, ['solicitudes', 'consentimientos', 'supresion'], true))
        <section class="card mb-4 p-4" aria-label="Paciente">
            @if ($patient)
                <div class="flex flex-wrap items-center gap-3 text-sm">
                    <span class="field-label mb-0">Paciente</span>
                    <span class="font-medium text-ink" data-testid="dp-paciente">{{ $patient->full_name }}</span>
                    <span class="text-xs text-mute">{{ $patient->clinical_record_number }}</span>
                    <button type="button" class="btn-ghost text-xs" wire:click="clearPatient">Quitar</button>
                    @if ($can['requestsRead'])
                        <a href="{{ route('data-protection.export', $patient) }}" class="btn-outline ml-auto text-xs" data-testid="dp-exportar">
                            <i class="ph ph-download-simple" aria-hidden="true"></i> Exportar datos (JSON)
                        </a>
                    @endif
                </div>
            @else
                <x-input name="patientSearch" id="dp-patient-search" label="Paciente" hint="Opcional en solicitudes; necesario para consentimientos, supresión y exportación." placeholder="Nombre, DNI o celular" autocomplete="off" wire:model.live.debounce.300ms="patientSearch" />
                @if ($patientResults->isNotEmpty())
                    <ul class="mt-1 max-h-48 overflow-y-auto rounded-lg border border-line bg-card text-sm" role="listbox" aria-label="Pacientes encontrados">
                        @foreach ($patientResults as $result)
                            <li wire:key="dp-pr-{{ $result->id }}">
                                <button type="button" class="w-full px-3 py-2 text-left hover:bg-accent-50" wire:click="pickPatient({{ $result->id }})">
                                    {{ $result->full_name }} <span class="text-xs text-mute">{{ $result->clinical_record_number }}</span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                @elseif (mb_strlen(trim($patientSearch)) >= 2)
                    <p class="field-hint">Sin coincidencias.</p>
                @endif
            @endif
        </section>
    @endif

    {{-- ── Solicitudes ARCO ── --}}
    @if ($tab === 'solicitudes')
        <section class="card mb-4 p-4" aria-labelledby="dp-resumen">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h2 id="dp-resumen" class="text-sm font-semibold text-ink">Resumen</h2>
                    <p class="mt-1 text-2xl font-bold tabular-nums text-ink" data-testid="dp-total">{{ $statusCounts->sum() }} {{ $statusCounts->sum() === 1 ? 'solicitud' : 'solicitudes' }}</p>
                    @if ($overdueCount > 0)
                        <p class="mt-1 text-sm text-danger" data-testid="dp-vencidas"><i class="ph ph-warning" aria-hidden="true"></i> {{ $overdueCount }} {{ $overdueCount === 1 ? 'abierta pasó' : 'abiertas pasaron' }} su plazo</p>
                    @endif
                </div>
                @if ($can['requestsWrite'])
                    <button type="button" class="btn-primary" wire:click="openRequestForm" data-testid="dp-nueva-solicitud">Nueva solicitud</button>
                @endif
            </div>
            <ul class="mt-3 flex flex-wrap gap-2" aria-label="Solicitudes por estado">
                @foreach (ArcoRequestStatus::cases() as $option)
                    <li>
                        <button type="button" wire:click="$set('filterStatus', '{{ $filterStatus === $option->value ? '' : $option->value }}')"
                                @class(['rounded-full border px-3 py-1 text-xs', 'border-accent bg-accent-50 text-accent font-semibold' => $filterStatus === $option->value, 'border-line text-ink-2 hover:border-accent' => $filterStatus !== $option->value])
                                aria-pressed="{{ $filterStatus === $option->value ? 'true' : 'false' }}">
                            {{ $option->label() }}: <span class="tabular-nums">{{ (int) ($statusCounts[$option->value] ?? 0) }}</span>
                        </button>
                    </li>
                @endforeach
            </ul>
            <div class="mt-3 max-w-xs">
                <x-select name="filterType" label="Tipo" wire:model.live="filterType" placeholder="Todos los tipos">
                    @foreach (ArcoRequestType::cases() as $option)
                        <option value="{{ $option->value }}">{{ $option->label() }}</option>
                    @endforeach
                </x-select>
            </div>
        </section>

        @if ($showRequestForm && $can['requestsWrite'])
            <form wire:submit="saveRequest" class="card mb-4 grid gap-3 p-4 sm:grid-cols-2" aria-label="Nueva solicitud ARCO" novalidate>
                <p class="text-sm font-semibold text-ink sm:col-span-2">Nueva solicitud {{ $patient ? 'de '.$patient->full_name : '(sin paciente vinculado)' }}</p>
                <x-input name="reqForm.requester_name" label="Nombre del solicitante" hint="El titular o su representante." wire:model="reqForm.requester_name" />
                <x-input name="reqForm.requester_email" type="email" label="Correo del solicitante" wire:model="reqForm.requester_email" />
                <x-select name="reqForm.request_type" label="Tipo de solicitud" wire:model="reqForm.request_type" :placeholder="null">
                    @foreach (ArcoRequestType::cases() as $option)
                        <option value="{{ $option->value }}">{{ $option->label() }}</option>
                    @endforeach
                </x-select>
                <x-textarea name="reqForm.notes" label="Notas" rows="2" wire:model="reqForm.notes" />
                <p class="field-hint sm:col-span-2">El plazo de respuesta se calcula a 30 días desde hoy (pendiente de confirmar con el reglamento vigente).</p>
                <div class="flex gap-2 sm:col-span-2">
                    <button type="submit" class="btn-primary" data-testid="dp-guardar-solicitud">Registrar solicitud</button>
                    <button type="button" class="btn-outline" wire:click="$set('showRequestForm', false)">Cancelar</button>
                </div>
            </form>
        @endif

        @if ($requests->isEmpty())
            <div class="card"><x-empty-state icon="ph-shield-check" title="No hay solicitudes con estos filtros." /></div>
        @else
            <div class="card relative overflow-x-auto">
                <table class="w-full min-w-[820px] text-left text-sm" data-testid="dp-solicitudes">
                    <caption class="sr-only">Solicitudes ARCO</caption>
                    <thead class="border-b border-line text-xs uppercase tracking-wide text-mute">
                        <tr>
                            <th scope="col" class="px-4 py-3 font-medium">Recibida</th>
                            <th scope="col" class="px-4 py-3 font-medium">Solicitante</th>
                            <th scope="col" class="px-4 py-3 font-medium">Tipo</th>
                            <th scope="col" class="px-4 py-3 font-medium">Plazo</th>
                            <th scope="col" class="px-4 py-3 font-medium">Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($requests as $req)
                            <tr class="border-t border-line align-top" wire:key="dp-req-{{ $req->id }}">
                                <td class="px-4 py-3 tabular-nums">{{ ClinicClock::toLocal($req->received_at)->format('d/m/Y') }}</td>
                                <td class="px-4 py-3">
                                    <span class="font-medium text-ink">{{ $req->requester_name }}</span>
                                    <p class="text-xs text-mute">{{ $req->requester_email }}@if ($req->patient) · {{ $req->patient->full_name }}@endif</p>
                                    @if ($editingNotesId === $req->id)
                                        <form wire:submit="saveRequestNotes" class="mt-2 space-y-2">
                                            <x-textarea name="editNotes" label="Notas" rows="2" wire:model="editNotes" />
                                            <div class="flex gap-2"><button type="submit" class="btn-primary text-xs">Guardar</button><button type="button" class="btn-ghost text-xs" wire:click="$set('editingNotesId', null)">Cancelar</button></div>
                                        </form>
                                    @else
                                        @if ($req->notes)<p class="mt-1 whitespace-pre-line text-xs text-ink-2">{{ $req->notes }}</p>@endif
                                        @if ($can['requestsWrite'])<button type="button" class="mt-1 text-xs text-accent hover:underline" wire:click="editRequestNotes({{ $req->id }})">{{ $req->notes ? 'Editar notas' : 'Añadir notas' }}</button>@endif
                                    @endif
                                </td>
                                <td class="px-4 py-3">{{ $req->request_type->label() }}</td>
                                <td class="px-4 py-3 tabular-nums">
                                    <span @class(['font-semibold text-danger' => $req->isOverdue()])>{{ ClinicClock::toLocal($req->deadline_at)->format('d/m/Y') }}</span>
                                    @if ($req->isOverdue())<p class="text-xs text-danger">Vencida</p>@endif
                                    @if ($req->resolved_at)<p class="text-xs text-mute">Resuelta {{ ClinicClock::toLocal($req->resolved_at)->format('d/m/Y') }}</p>@endif
                                </td>
                                <td class="px-4 py-3">
                                    @if ($can['requestsWrite'])
                                        <label for="dp-req-status-{{ $req->id }}" class="sr-only">Estado</label>
                                        <select id="dp-req-status-{{ $req->id }}" class="field py-1 text-xs" wire:change="setRequestStatus({{ $req->id }}, $event.target.value)">
                                            @foreach (ArcoRequestStatus::cases() as $option)
                                                <option value="{{ $option->value }}" @selected($req->status === $option)>{{ $option->label() }}</option>
                                            @endforeach
                                        </select>
                                    @else
                                        <x-badge-status :status="$req->status" />
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $requests->links() }}</div>
        @endif
    @endif

    {{-- ── Consentimientos ── --}}
    @if ($tab === 'consentimientos')
        @if ($patient)
            <div class="mb-4 grid gap-4 nav:grid-cols-2">
                <section class="card p-4" aria-labelledby="dp-vigentes">
                    <h2 id="dp-vigentes" class="mb-2 text-sm font-semibold text-ink">Estado vigente por finalidad</h2>
                    @if ($current->isEmpty())
                        <p class="text-sm text-mute">Sin consentimientos registrados.</p>
                    @else
                        <ul class="space-y-1 text-sm" data-testid="dp-vigentes">
                            @foreach ($current as $c)
                                <li class="flex items-center justify-between gap-2" wire:key="dp-cur-{{ $c->id }}">
                                    <span class="text-ink">{{ PrivacyConsent::purposeLabel($c->purpose) }}</span>
                                    <span @class(['rounded-full px-2.5 py-0.5 text-xs font-semibold', 'bg-ok-50 text-ok' => $c->granted, 'bg-danger-50 text-danger' => ! $c->granted])>
                                        {{ $c->granted ? 'Otorgado' : 'Retirado' }} · {{ ClinicClock::toLocal($c->granted ? $c->granted_at : $c->withdrawn_at)->format('d/m/Y') }}
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>

                @if ($can['consentsWrite'])
                    <form wire:submit="saveConsent" class="card grid gap-3 p-4" aria-label="Registrar consentimiento" novalidate>
                        <p class="text-sm font-semibold text-ink">Registrar otorgamiento o retiro</p>
                        <div>
                            <x-input name="consentForm.purpose" label="Finalidad" list="dp-purposes" hint="Elige una sugerida o escribe otra." wire:model="consentForm.purpose" />
                            <datalist id="dp-purposes">
                                @foreach (PrivacyConsent::PURPOSES as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </datalist>
                        </div>
                        <x-select name="consentForm.granted" label="Decisión del titular" wire:model="consentForm.granted" :placeholder="null">
                            <option value="1">Otorga el consentimiento</option>
                            <option value="0">Retira el consentimiento</option>
                        </x-select>
                        @if ($templates->isNotEmpty())
                            <x-select name="consentForm.document_template_id" label="Plantilla de consentimiento" hint="Si eliges una, se guarda su texto tal cual." wire:model.live="consentForm.document_template_id" placeholder="Sin plantilla">
                                @foreach ($templates as $tpl)
                                    <option value="{{ $tpl->id }}">{{ $tpl->name }} (v{{ $tpl->version }})</option>
                                @endforeach
                            </x-select>
                        @endif
                        @if ($consentForm['document_template_id'] === '')
                            <x-textarea name="consentForm.provided_text" label="Texto mostrado al titular" rows="3" wire:model="consentForm.provided_text" />
                        @endif
                        <div><button type="submit" class="btn-primary" data-testid="dp-guardar-consentimiento">Registrar</button></div>
                    </form>
                @endif
            </div>
        @else
            <p class="card mb-4 p-4 text-sm text-mute">Elige un paciente para ver su estado vigente y registrar consentimientos. Abajo, los últimos eventos de la clínica.</p>
        @endif

        <h2 class="mb-2 text-sm font-semibold text-ink">Historial (no se modifica: cada cambio es un evento nuevo)</h2>
        @if ($consents->isEmpty())
            <div class="card"><x-empty-state icon="ph-handshake" title="Sin consentimientos registrados." /></div>
        @else
            <div class="card relative overflow-x-auto">
                <table class="w-full min-w-[680px] text-left text-sm" data-testid="dp-consentimientos">
                    <caption class="sr-only">Historial de consentimientos</caption>
                    <thead class="border-b border-line text-xs uppercase tracking-wide text-mute">
                        <tr>
                            <th scope="col" class="px-4 py-3 font-medium">Fecha</th>
                            <th scope="col" class="px-4 py-3 font-medium">Paciente</th>
                            <th scope="col" class="px-4 py-3 font-medium">Finalidad</th>
                            <th scope="col" class="px-4 py-3 font-medium">Decisión</th>
                            <th scope="col" class="px-4 py-3 font-medium">Registró</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($consents as $c)
                            <tr class="border-t border-line align-top" wire:key="dp-con-{{ $c->id }}">
                                <td class="px-4 py-3 tabular-nums">{{ ClinicClock::toLocal($c->created_at)->format('d/m/Y H:i') }}</td>
                                <td class="px-4 py-3">{{ $c->patient?->full_name ?? '—' }}</td>
                                <td class="px-4 py-3">
                                    {{ PrivacyConsent::purposeLabel($c->purpose) }}
                                    @if ($c->provided_text)
                                        <details class="text-xs text-mute"><summary class="cursor-pointer">Texto mostrado{{ $c->document_template_version ? ' (plantilla v'.$c->document_template_version.')' : '' }}</summary><p class="mt-1 whitespace-pre-line">{{ $c->provided_text }}</p></details>
                                    @endif
                                </td>
                                <td class="px-4 py-3">{{ $c->granted ? 'Otorgó' : 'Retiró' }}</td>
                                <td class="px-4 py-3 text-ink-2">{{ $c->recorder?->name ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $consents->links() }}</div>
        @endif
    @endif

    {{-- ── Retención ── --}}
    @if ($tab === 'retencion')
        <p class="mb-4 text-sm text-ink-2">Cada política fija cuántos años se conserva una categoría de datos y, si hay, un bloqueo legal. Solo «email», «phone» e «identity» pueden suprimirse; otras categorías (por ejemplo «clinical») documentan el plazo y siempre se conservan. Los años se cuentan desde la última modificación de la ficha del paciente.</p>

        @if ($can['retentionWrite'])
            <form wire:submit="savePolicy" class="card mb-4 grid gap-3 p-4 sm:grid-cols-4" aria-label="Nueva política de retención" novalidate>
                <div>
                    <x-input name="policyForm.data_category" label="Categoría de datos" list="dp-categories" wire:model="policyForm.data_category" />
                    <datalist id="dp-categories">
                        @foreach (DataProtectionService::ERASURE_LABELS as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </datalist>
                </div>
                <x-input name="policyForm.retention_years" type="number" min="0" label="Años de conservación" hint="0 = sin plazo por antigüedad." wire:model="policyForm.retention_years" />
                <x-date name="policyForm.legal_hold_until" label="Bloqueo legal hasta" wire:model="policyForm.legal_hold_until" />
                <div class="flex items-end"><button type="submit" class="btn-primary" data-testid="dp-guardar-politica">Crear política</button></div>
            </form>
        @endif

        @if ($policies->isEmpty())
            <div class="card"><x-empty-state icon="ph-archive" title="No hay políticas de retención activas." /></div>
        @else
            <div class="card relative overflow-x-auto">
                <table class="w-full min-w-[640px] text-left text-sm" data-testid="dp-politicas">
                    <caption class="sr-only">Políticas de retención activas</caption>
                    <thead class="border-b border-line text-xs uppercase tracking-wide text-mute">
                        <tr>
                            <th scope="col" class="px-4 py-3 font-medium">Categoría</th>
                            <th scope="col" class="px-4 py-3 font-medium">Años</th>
                            <th scope="col" class="px-4 py-3 font-medium">Bloqueo legal hasta</th>
                            <th scope="col" class="px-4 py-3"><span class="sr-only">Acciones</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($policies as $policy)
                            <tr class="border-t border-line align-top" wire:key="dp-pol-{{ $policy->id }}">
                                <td class="px-4 py-3">
                                    <span class="font-medium text-ink">{{ $policy->data_category }}</span>
                                    @unless (array_key_exists($policy->data_category, DataProtectionService::ERASURE_FIELDS))<p class="text-xs text-mute">Solo documenta: siempre se conserva.</p>@endunless
                                </td>
                                @if ($editingPolicyId === $policy->id)
                                    <td class="px-4 py-3"><x-input name="policyEdit.retention_years" type="number" min="0" label="Años" wire:model="policyEdit.retention_years" /></td>
                                    <td class="px-4 py-3"><x-date name="policyEdit.legal_hold_until" label="Bloqueo legal hasta" wire:model="policyEdit.legal_hold_until" /></td>
                                    <td class="px-4 py-3 text-right"><button type="button" class="btn-primary text-xs" wire:click="updatePolicy">Guardar</button> <button type="button" class="btn-ghost text-xs" wire:click="$set('editingPolicyId', null)">Cancelar</button></td>
                                @else
                                    <td class="px-4 py-3 tabular-nums">{{ $policy->retention_years === 0 ? 'Sin plazo' : $policy->retention_years }}</td>
                                    <td class="px-4 py-3 tabular-nums">{{ $policy->legal_hold_until?->format('d/m/Y') ?? '—' }}</td>
                                    <td class="px-4 py-3 text-right">
                                        @if ($can['retentionWrite'])
                                            <button type="button" class="btn-ghost text-xs" wire:click="editPolicy({{ $policy->id }})">Editar</button>
                                            <button type="button" class="btn-ghost text-xs" wire:click="deactivatePolicy({{ $policy->id }})">Desactivar</button>
                                            <button type="button" class="btn-ghost text-xs text-danger" wire:click="deletePolicy({{ $policy->id }})" wire:confirm="¿Eliminar esta política de retención?">Eliminar</button>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endif

    {{-- ── Supresión ── --}}
    @if ($tab === 'supresion')
        @if ($can['requestsWrite'])
            <section class="card mb-4 p-4" aria-labelledby="dp-supresion-titulo">
                <h2 id="dp-supresion-titulo" class="text-sm font-semibold text-ink">Supresión parcial de datos</h2>
                <p class="mt-1 text-xs text-mute">{{ DataProtectionService::ERASURE_COVERAGE_NOTE }} El paciente nunca se elimina. Solo se borra una categoría si tiene política activa y ya venció su plazo y su bloqueo legal.</p>
                @if (! $patient)
                    <p class="mt-3 text-sm text-mute">Elige un paciente arriba para ejecutar una supresión.</p>
                @else
                    <form wire:submit="runErasure" wire:confirm="Se vaciarán los datos elegidos que la política permita. ¿Continuar?" class="mt-3 grid gap-3 sm:grid-cols-2" aria-label="Ejecutar supresión" novalidate>
                        <fieldset class="sm:col-span-2">
                            <legend class="field-label">Categorías a suprimir</legend>
                            <div class="flex flex-wrap gap-4">
                                @foreach (DataProtectionService::ERASURE_LABELS as $value => $label)
                                    @php($pol = $policies->get($value))
                                    <label class="flex items-center gap-2 text-sm text-ink">
                                        <input type="checkbox" value="{{ $value }}" wire:model="erasureCategories" class="rounded border-line text-accent focus:ring-accent">
                                        {{ $label }}
                                        <span class="text-xs text-mute">({{ $pol ? ($pol->retention_years === 0 ? 'sin plazo' : $pol->retention_years.' años').($pol->legal_hold_until ? ', bloqueo hasta '.$pol->legal_hold_until->format('d/m/Y') : '') : 'sin política: se conserva' }})</span>
                                    </label>
                                @endforeach
                            </div>
                            <x-field-error name="erasure.categories" id="erasure-categories-error" />
                        </fieldset>
                        <x-select name="erasure.request_id" label="Solicitud vinculada" wire:model="erasureRequestId" placeholder="Ninguna">
                            @foreach ($erasureRequests as $er)
                                <option value="{{ $er->id }}">{{ $er->request_type->label() }} · {{ ClinicClock::toLocal($er->received_at)->format('d/m/Y') }} · {{ $er->status->label() }}</option>
                            @endforeach
                        </x-select>
                        <x-textarea name="erasure.rationale" label="Motivo" rows="2" wire:model="erasureRationale" />
                        <div class="sm:col-span-2">
                            <button type="submit" class="btn-primary" data-testid="dp-ejecutar-supresion">Ejecutar supresión</button>
                        </div>
                    </form>
                @endif
            </section>
        @endif

        @if ($logs !== null)
            <h2 class="mb-2 text-sm font-semibold text-ink">Bitácora de supresiones</h2>
            @if ($logs->isEmpty())
                <div class="card"><x-empty-state icon="ph-eraser" title="Aún no se ejecutaron supresiones." /></div>
            @else
                <div class="card relative overflow-x-auto">
                    <table class="w-full min-w-[720px] text-left text-sm" data-testid="dp-bitacora">
                        <caption class="sr-only">Bitácora de supresiones</caption>
                        <thead class="border-b border-line text-xs uppercase tracking-wide text-mute">
                            <tr>
                                <th scope="col" class="px-4 py-3 font-medium">Fecha</th>
                                <th scope="col" class="px-4 py-3 font-medium">Paciente</th>
                                <th scope="col" class="px-4 py-3 font-medium">Suprimido</th>
                                <th scope="col" class="px-4 py-3 font-medium">Conservado</th>
                                <th scope="col" class="px-4 py-3 font-medium">Ejecutó</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($logs as $log)
                                <tr class="border-t border-line align-top" wire:key="dp-log-{{ $log->id }}">
                                    <td class="px-4 py-3 tabular-nums">{{ ClinicClock::toLocal($log->executed_at)->format('d/m/Y H:i') }}</td>
                                    <td class="px-4 py-3">{{ $log->patient?->full_name ?? '—' }}@if ($log->rationale)<p class="text-xs text-mute">{{ $log->rationale }}</p>@endif</td>
                                    <td class="px-4 py-3">{{ collect($log->erased_categories)->map(fn ($c) => DataProtectionService::ERASURE_LABELS[$c] ?? $c)->implode(', ') ?: '—' }}</td>
                                    <td class="px-4 py-3">{{ collect($log->retained_categories)->map(fn ($c) => DataProtectionService::ERASURE_LABELS[$c] ?? $c)->implode(', ') ?: '—' }}</td>
                                    <td class="px-4 py-3 text-ink-2">{{ $log->executor?->name ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="mt-4">{{ $logs->links() }}</div>
            @endif
        @endif
    @endif

    {{-- ── Incidentes ── --}}
    @if ($tab === 'incidentes')
        <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
            <div class="w-full max-w-xs">
                <x-select name="filterBreach" label="Estado" wire:model.live="filterBreach" placeholder="Todos">
                    @foreach (DataBreachStatus::cases() as $option)
                        <option value="{{ $option->value }}">{{ $option->label() }}</option>
                    @endforeach
                </x-select>
            </div>
            @if ($can['breachesWrite'])
                <button type="button" class="btn-primary" wire:click="$toggle('showBreachForm')" data-testid="dp-nuevo-incidente">Registrar incidente</button>
            @endif
        </div>

        @if ($showBreachForm && $can['breachesWrite'])
            <form wire:submit="saveBreach" class="card mb-4 grid gap-3 p-4 sm:grid-cols-2" aria-label="Registrar incidente" novalidate>
                <x-input name="breachForm.occurred_at" type="datetime-local" label="Fecha y hora del incidente" hint="Vacío = ahora." wire:model="breachForm.occurred_at" />
                <x-input name="breachForm.affected_people" type="number" min="0" label="Personas afectadas" wire:model="breachForm.affected_people" />
                <div class="sm:col-span-2"><x-textarea name="breachForm.description" label="Descripción" rows="3" wire:model="breachForm.description" /></div>
                <div class="sm:col-span-2"><x-input name="breachForm.data_involved" label="Datos involucrados" hint="Separados por comas." wire:model="breachForm.data_involved" /></div>
                <div class="flex gap-2 sm:col-span-2">
                    <button type="submit" class="btn-primary" data-testid="dp-guardar-incidente">Registrar</button>
                    <button type="button" class="btn-outline" wire:click="$set('showBreachForm', false)">Cancelar</button>
                </div>
            </form>
        @endif

        @if ($breaches->isEmpty())
            <div class="card"><x-empty-state icon="ph-shield-warning" title="No hay incidentes registrados." /></div>
        @else
            <div class="card relative overflow-x-auto">
                <table class="w-full min-w-[760px] text-left text-sm" data-testid="dp-incidentes">
                    <caption class="sr-only">Incidentes de seguridad</caption>
                    <thead class="border-b border-line text-xs uppercase tracking-wide text-mute">
                        <tr>
                            <th scope="col" class="px-4 py-3 font-medium">Ocurrió</th>
                            <th scope="col" class="px-4 py-3 font-medium">Descripción</th>
                            <th scope="col" class="px-4 py-3 text-right font-medium">Afectados</th>
                            <th scope="col" class="px-4 py-3 font-medium">Comunicado</th>
                            <th scope="col" class="px-4 py-3 font-medium">Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($breaches as $breach)
                            <tr class="border-t border-line align-top" wire:key="dp-br-{{ $breach->id }}">
                                <td class="px-4 py-3 tabular-nums">{{ ClinicClock::toLocal($breach->occurred_at)->format('d/m/Y H:i') }}</td>
                                <td class="px-4 py-3">
                                    <span class="whitespace-pre-line text-ink">{{ $breach->description }}</span>
                                    @if ($breach->data_involved !== [])<p class="text-xs text-mute">{{ implode(', ', $breach->data_involved) }}</p>@endif
                                </td>
                                <td class="px-4 py-3 text-right tabular-nums">{{ $breach->affected_people ?? '—' }}</td>
                                <td class="px-4 py-3 tabular-nums">{{ $breach->notified_authority_at ? ClinicClock::toLocal($breach->notified_authority_at)->format('d/m/Y') : '—' }}</td>
                                <td class="px-4 py-3">
                                    @if ($can['breachesWrite'])
                                        <label for="dp-br-status-{{ $breach->id }}" class="sr-only">Estado</label>
                                        <select id="dp-br-status-{{ $breach->id }}" class="field py-1 text-xs" wire:change="setBreachStatus({{ $breach->id }}, $event.target.value)">
                                            @foreach (DataBreachStatus::cases() as $option)
                                                <option value="{{ $option->value }}" @selected($breach->status === $option)>{{ $option->label() }}</option>
                                            @endforeach
                                        </select>
                                    @else
                                        <x-badge-status :status="$breach->status" />
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $breaches->links() }}</div>
        @endif
    @endif
</div>

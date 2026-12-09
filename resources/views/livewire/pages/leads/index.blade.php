<?php

use App\Enums\IdentityDocumentType;
use App\Enums\LeadStatus;
use App\Models\Lead;
use App\Services\Leads\LeadIntakeService;
use App\Services\Leads\LeadRules;
use App\Services\Leads\LeadService;
use App\Support\ClinicClock;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    #[Url(as: 'estado')]
    public string $status = '';

    #[Url(as: 'q')]
    public string $search = '';

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $full_name = '';

    public string $phone = '';

    public string $email = '';

    public string $motive = '';

    public string $description = '';

    /** @var list<string> */
    public array $availability_days = [];

    public string $availability_slot = '';

    public string $lead_status = 'new';

    public ?int $convertingId = null;

    public string $first_names = '';

    public string $paternal_surname = '';

    public string $maternal_surname = '';

    public string $document_type = 'dni';

    public string $document_number = '';

    public string $birth_date = '';

    public string $phone_e164 = '';

    public string $patient_email = '';

    public bool $data_consent = false;

    public ?string $notice = null;

    public ?string $noticeLink = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('leads.read'), 403);
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function openCreate(): void
    {
        $this->authorizeWrite();
        $this->resetForm();
        $this->showForm = true;
    }

    public function openEdit(int $id): void
    {
        $this->authorizeWrite();
        $lead = Lead::query()->findOrFail($id);
        $this->resetForm();
        $this->editingId = $lead->id;
        $this->full_name = $lead->full_name;
        $this->phone = $lead->phone;
        $this->email = (string) $lead->email;
        $this->motive = $lead->motive;
        $this->description = (string) $lead->description;
        $this->availability_days = $lead->availability_days ?? [];
        $this->availability_slot = (string) $lead->availability_slot;
        $this->lead_status = $lead->status->value;
        $this->showForm = true;
    }

    public function cancelForm(): void
    {
        $this->resetForm();
    }

    public function save(LeadIntakeService $intake, LeadService $leads): void
    {
        $this->authorizeWrite();
        $rules = LeadRules::intake();
        unset($rules['website']);
        if ($this->editingId !== null) {
            $rules['lead_status'] = ['required', Rule::in([LeadStatus::New->value, LeadStatus::Contacted->value, LeadStatus::Discarded->value, LeadStatus::Converted->value])];
        }

        $validated = $this->validate($rules, LeadRules::messages());
        $data = LeadRules::clean([
            'full_name' => $validated['full_name'],
            'phone' => $validated['phone'],
            'email' => $validated['email'] ?? null,
            'motive' => $validated['motive'],
            'description' => $validated['description'] ?? null,
            'availability_days' => $validated['availability_days'] ?? null,
            'availability_slot' => $validated['availability_slot'] ?? null,
        ]);

        if ($this->editingId !== null) {
            $lead = Lead::query()->findOrFail($this->editingId);
            $leads->update($lead, [...$data, 'status' => $validated['lead_status']]);
            $this->notice = 'Solicitud guardada.';
            $this->noticeLink = null;
            $this->resetForm();

            return;
        }

        // Alta manual: misma regla que el formulario web (si ya es paciente, va a Seguimiento).
        abort_unless(auth()->user()?->can('patients.view'), 403);
        $outcome = $intake->route((int) auth()->user()->clinic_id, $data, (int) auth()->id());

        if ($outcome['outcome'] === 'recall_queued') {
            $names = $outcome['recalled_patients']->map(fn ($p) => $p->full_name)->implode(', ');
            $this->notice = $names.' ya es paciente: se añadió una llamada en Seguimiento.';
            $this->noticeLink = route('recalls.index');
        } else {
            $this->notice = 'Solicitud registrada.';
            $this->noticeLink = null;
        }
        $this->resetForm();
    }

    public function setStatus(int $id, string $status, LeadService $leads): void
    {
        $this->authorizeWrite();
        abort_unless(in_array($status, [LeadStatus::Contacted->value, LeadStatus::Discarded->value, LeadStatus::New->value], true), 422);
        $leads->update(Lead::query()->findOrFail($id), ['status' => $status]);
    }

    public function openConvert(int $id): void
    {
        $this->authorizeConvert();
        $lead = Lead::query()->findOrFail($id);
        $this->resetForm();
        [$first, $last] = LeadService::splitName($lead->full_name);
        $this->convertingId = $lead->id;
        $this->first_names = $first;
        $this->paternal_surname = $last;
        $this->phone_e164 = LeadService::suggestedE164($lead->phone);
        $this->patient_email = (string) $lead->email;
    }

    public function convert(LeadService $leads): void
    {
        $this->authorizeConvert();
        $lead = Lead::query()->findOrFail((int) $this->convertingId);

        $validated = $this->validate([
            'document_type' => ['required', Rule::enum(IdentityDocumentType::class)],
            'document_number' => [
                Rule::requiredIf(fn () => $this->document_type !== IdentityDocumentType::None->value),
                'nullable', 'string', 'max:15',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($this->document_type === IdentityDocumentType::Dni->value && ! preg_match('/^\d{8}$/', (string) $value)) {
                        $fail('El DNI debe tener exactamente 8 dígitos.');
                    }
                },
            ],
            'first_names' => ['required', 'string', 'min:2', 'max:80'],
            'paternal_surname' => ['required', 'string', 'min:2', 'max:60'],
            'maternal_surname' => ['nullable', 'string', 'max:60'],
            'birth_date' => ['nullable', 'date', 'before_or_equal:'.ClinicClock::today()->toDateString()],
            'phone_e164' => ['nullable', 'regex:/^\+51\d{9}$/'],
            'patient_email' => ['nullable', 'email:rfc', 'max:150'],
            'data_consent' => ['accepted'],
        ], [
            'document_number.required' => 'Ingresa el número de documento.',
            'first_names.required' => 'Escribe los nombres.',
            'paternal_surname.required' => 'Escribe el apellido paterno.',
            'birth_date.before_or_equal' => 'La fecha de nacimiento no puede ser futura.',
            'phone_e164.regex' => 'Ingresa un celular peruano válido (+51 y 9 dígitos).',
            'patient_email.email' => 'Ingresa un correo válido.',
            'data_consent.accepted' => 'Acepta el consentimiento para guardar los datos del paciente.',
        ]);

        $result = $leads->convert($lead, [
            'document_type' => $validated['document_type'],
            'document_number' => $this->document_type === IdentityDocumentType::None->value ? null : ($validated['document_number'] ?: null),
            'first_names' => $validated['first_names'],
            'paternal_surname' => $validated['paternal_surname'],
            'maternal_surname' => $validated['maternal_surname'] ?: null,
            'birth_date' => $validated['birth_date'] ?: null,
            'phone_e164' => $validated['phone_e164'] ?: null,
            'email' => $validated['patient_email'] ?: null,
        ], auth()->user());

        $this->notice = 'Paciente creado: '.$result['patient']->full_name.' ('.$result['patient']->clinical_record_number.').';
        $this->noticeLink = route('patients.show', $result['patient']);
        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->reset([
            'showForm', 'editingId', 'full_name', 'phone', 'email', 'motive', 'description', 'availability_days', 'availability_slot', 'lead_status',
            'convertingId', 'first_names', 'paternal_surname', 'maternal_surname', 'document_type', 'document_number', 'birth_date', 'phone_e164', 'patient_email', 'data_consent',
        ]);
        $this->resetErrorBag();
    }

    private function authorizeWrite(): void
    {
        abort_unless(auth()->user()?->can('leads.write'), 403);
    }

    private function authorizeConvert(): void
    {
        abort_unless(auth()->user()?->can('leads.write') && auth()->user()?->can('patients.create'), 403);
    }

    public function with(LeadService $leads): array
    {
        $user = auth()->user();

        return [
            'leads' => $leads->list($this->status, $this->search, 20),
            'statuses' => LeadStatus::cases(),
            'canWrite' => (bool) $user?->can('leads.write'),
            'canConvert' => (bool) ($user?->can('leads.write') && $user?->can('patients.create')),
            'converting' => $this->convertingId !== null ? Lead::query()->find($this->convertingId) : null,
            'documentTypes' => IdentityDocumentType::cases(),
        ];
    }
}; ?>

<div>
    <x-page-header title="Prospectos" subtitle="Solicitudes recibidas desde el formulario web de la clínica.">
        @if ($canWrite)
            <x-slot:actions>
                <button type="button" class="btn-primary" wire:click="openCreate" data-testid="nuevo-prospecto">Nueva solicitud</button>
            </x-slot:actions>
        @endif
    </x-page-header>

    @if ($notice)
        <p class="mb-4 rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink" role="status" data-testid="aviso-prospecto">
            {{ $notice }}
            @if ($noticeLink)<a href="{{ $noticeLink }}" wire:navigate class="ml-1 text-accent underline">Abrir</a>@endif
        </p>
    @endif

    <div class="mb-4 grid gap-3 sm:grid-cols-3">
        <div class="sm:col-span-2">
            <x-input name="search" label="Buscar" wire:model.live.debounce.300ms="search" placeholder="Nombre, teléfono o correo" />
        </div>
        <x-select name="status" label="Estado" wire:model.live="status" placeholder="Ver todos los estados">
            @foreach ($statuses as $option)
                <option value="{{ $option->value }}">{{ $option->label() }}</option>
            @endforeach
        </x-select>
    </div>

    @if ($canWrite && $showForm)
        <form wire:submit="save" class="card mb-4 grid gap-3 p-4 sm:grid-cols-2" aria-label="{{ $editingId ? 'Editar solicitud' : 'Nueva solicitud' }}" novalidate>
            <div class="flex flex-wrap items-center justify-between gap-2 sm:col-span-2">
                <p class="text-sm font-semibold text-ink">{{ $editingId ? 'Editar solicitud' : 'Nueva solicitud' }}</p>
                <button type="button" class="btn-ghost text-sm" wire:click="cancelForm">Cancelar</button>
            </div>
            <x-input name="full_name" label="Nombre completo" wire:model="full_name" required />
            <x-input name="phone" label="Teléfono" wire:model="phone" required />
            <x-input name="email" label="Correo" type="email" wire:model="email" />
            <x-input name="motive" label="Motivo" wire:model="motive" required />
            <div class="sm:col-span-2">
                <x-textarea name="description" label="Descripción" wire:model="description" />
            </div>
            <fieldset class="sm:col-span-2">
                <legend class="field-label">¿Qué días podemos llamarle?</legend>
                <div class="mt-1 flex flex-wrap gap-3">
                    @foreach (\App\Models\Lead::DAY_LABELS as $day => $short)
                        <label class="inline-flex items-center gap-1 text-sm text-ink">
                            <input type="checkbox" value="{{ $day }}" wire:model="availability_days" class="rounded border-line-field">
                            {{ $short }}
                        </label>
                    @endforeach
                </div>
            </fieldset>
            <x-select name="availability_slot" label="Franja" wire:model="availability_slot" placeholder="Cualquier hora">
                @foreach (\App\Models\Lead::SLOTS as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </x-select>
            @if ($editingId)
                <x-select name="lead_status" label="Estado" wire:model="lead_status" :placeholder="null">
                    @foreach ($statuses as $option)
                        <option value="{{ $option->value }}">{{ $option->label() }}</option>
                    @endforeach
                </x-select>
            @endif
            <div class="sm:col-span-2">
                <button type="submit" class="btn-primary" data-testid="guardar-prospecto">Guardar</button>
            </div>
        </form>
    @endif

    @if ($converting)
        <form wire:submit="convert" class="card mb-4 grid gap-3 p-4 sm:grid-cols-2" aria-label="Convertir en paciente" novalidate data-testid="convertir-form">
            <div class="flex flex-wrap items-center justify-between gap-2 sm:col-span-2">
                <p class="text-sm font-semibold text-ink">Convertir en paciente</p>
                <button type="button" class="btn-ghost text-sm" wire:click="cancelForm">Cancelar</button>
            </div>
            <div class="rounded-lg border border-line bg-bg px-3 py-2 text-sm text-ink-2 sm:col-span-2">
                <span class="font-semibold text-ink">Solicitud:</span> {{ $converting->full_name }} · {{ $converting->phone }}@if ($converting->email) · {{ $converting->email }}@endif
                <p class="mt-1 text-xs text-mute">El motivo y la disponibilidad no se copian a la ficha.</p>
            </div>
            <x-select name="document_type" label="Tipo de documento" wire:model.live="document_type" :placeholder="null">
                @foreach ($documentTypes as $type)
                    <option value="{{ $type->value }}">{{ $type->label() }}</option>
                @endforeach
            </x-select>
            @if ($document_type !== 'none')
                <x-input name="document_number" label="N.º de documento" wire:model="document_number" />
            @endif
            <x-input name="first_names" label="Nombres" wire:model="first_names" required />
            <x-input name="paternal_surname" label="Apellido paterno" wire:model="paternal_surname" required />
            <x-input name="maternal_surname" label="Apellido materno" wire:model="maternal_surname" />
            <x-input name="birth_date" label="Fecha de nacimiento" type="date" wire:model="birth_date" hint="Sin fecha queda como prospecto." />
            <x-input name="phone_e164" label="Celular" wire:model="phone_e164" placeholder="+51987654321" />
            <x-input name="patient_email" label="Correo" type="email" wire:model="patient_email" />
            <label class="flex items-start gap-2 text-sm text-ink sm:col-span-2">
                <input type="checkbox" wire:model="data_consent" class="mt-0.5 rounded border-line-field">
                <span>El paciente aceptó el tratamiento de sus datos personales (Ley 29733).</span>
            </label>
            <x-field-error name="data_consent" />
            <div class="sm:col-span-2">
                <button type="submit" class="btn-primary" data-testid="crear-paciente">Crear paciente</button>
            </div>
        </form>
    @endif

    <p class="mb-2 text-sm text-mute" data-testid="total-prospectos">{{ $leads->total() }} {{ $leads->total() === 1 ? 'solicitud' : 'solicitudes' }}</p>

    @if ($leads->isEmpty())
        <div class="card">
            <x-empty-state icon="ph-tray" title="No hay solicitudes" />
            <p class="px-6 pb-6 text-center text-sm text-mute">Las solicitudes de personas que ya son pacientes van directo a Seguimiento: revísalo ahí antes de pensar que el formulario no funciona.</p>
        </div>
    @else
        <div class="card relative overflow-x-auto">
            <table class="w-full min-w-[760px] text-left text-sm">
                <thead class="border-b border-line text-xs uppercase tracking-wide text-mute">
                    <tr>
                        <th class="px-4 py-3 font-medium">Recibido</th>
                        <th class="px-4 py-3 font-medium">Nombre</th>
                        <th class="px-4 py-3 font-medium">Contacto</th>
                        <th class="px-4 py-3 font-medium">Motivo</th>
                        <th class="px-4 py-3 font-medium">Disponibilidad</th>
                        <th class="px-4 py-3 font-medium">Estado</th>
                        <th class="px-4 py-3 font-medium"><span class="sr-only">Acciones</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($leads as $lead)
                        <tr class="border-b border-line align-top last:border-0" wire:key="lead-{{ $lead->id }}">
                            <td class="px-4 py-3 whitespace-nowrap">{{ fmt_datetime($lead->created_at) }}</td>
                            <td class="px-4 py-3 font-medium text-ink">{{ $lead->full_name }}</td>
                            <td class="px-4 py-3">
                                <div>{{ $lead->phone }}</div>
                                @if ($lead->email)<div class="text-xs text-mute">{{ $lead->email }}</div>@endif
                            </td>
                            <td class="px-4 py-3">
                                {{ $lead->motive }}
                                @if ($lead->description)<p class="mt-1 text-xs text-mute">{{ \Illuminate\Support\Str::limit($lead->description, 120) }}</p>@endif
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap text-xs">
                                {{ collect($lead->availability_days ?? [])->map(fn ($d) => \App\Models\Lead::DAY_LABELS[$d] ?? $d)->implode(' ') ?: '—' }}
                                @if ($lead->availability_slot)<div class="text-mute">{{ \App\Models\Lead::SLOTS[$lead->availability_slot] ?? $lead->availability_slot }}</div>@endif
                            </td>
                            <td class="px-4 py-3"><x-badge-status :status="$lead->status" /></td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap justify-end gap-1">
                                    @if ($lead->status === \App\Enums\LeadStatus::Converted)
                                        @if ($lead->patient_id)
                                            <a href="{{ route('patients.show', $lead->patient_id) }}" wire:navigate class="btn-ghost text-xs">Abrir paciente</a>
                                        @endif
                                    @else
                                        @if ($canWrite)
                                            <button type="button" class="btn-ghost text-xs" wire:click="openEdit({{ $lead->id }})">Editar</button>
                                            @if ($lead->status === \App\Enums\LeadStatus::New)
                                                <button type="button" class="btn-ghost text-xs" wire:click="setStatus({{ $lead->id }}, 'contacted')">Marcar como contactado</button>
                                            @endif
                                            @if ($lead->status !== \App\Enums\LeadStatus::Discarded)
                                                <button type="button" class="btn-ghost text-xs" wire:click="setStatus({{ $lead->id }}, 'discarded')">Descartar</button>
                                            @endif
                                        @endif
                                        @if ($canConvert)
                                            <button type="button" class="btn-outline text-xs" wire:click="openConvert({{ $lead->id }})" data-testid="convertir-{{ $lead->id }}">Convertir en paciente</button>
                                        @endif
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $leads->links() }}</div>
    @endif
</div>

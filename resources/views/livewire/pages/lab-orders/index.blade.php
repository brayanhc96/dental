<?php

use App\Enums\LabImpressionType;
use App\Enums\LabOrderStatus;
use App\Enums\LabWorkType;
use App\Models\Contact;
use App\Models\LabOrder;
use App\Models\Patient;
use App\Services\LabOrderService;
use App\Support\ClinicClock;
use App\Support\Money;
use App\Support\MoneyFormatter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    #[Url(as: 'paciente', history: true)]
    public ?int $patientId = null;

    #[Url(as: 'laboratorio', history: true)]
    public string $labId = '';

    #[Url(as: 'estado', history: true)]
    public string $status = '';

    #[Url(as: 'buscar', history: true)]
    public string $search = '';

    /** @var array<string, string> */
    public array $form = [];

    /** Orden que se edita (null = orden nueva). */
    public ?int $editingId = null;

    public bool $showForm = false;

    /** Texto para buscar el paciente de una orden nueva. */
    public string $patientSearch = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('lab_orders.view'), 403);

        // Un ?paciente= de otra clínica o inexistente se ignora.
        if ($this->patientId !== null && ! Patient::query()->whereKey($this->patientId)->exists()) {
            $this->patientId = null;
        }

        $this->resetForm();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['patientId', 'labId', 'status', 'search'], true)) {
            $this->resetPage();
        }
    }

    private function authorizeManage(): void
    {
        abort_unless(auth()->user()?->can('lab_orders.manage'), 403);
    }

    private function resetForm(): void
    {
        $this->form = [
            'patient_id' => $this->patientId !== null ? (string) $this->patientId : '',
            'lab_contact_id' => (string) (Contact::query()->labs()->active()->orderBy('name')->value('id') ?? ''),
            'work_type' => LabWorkType::Crown->value,
            'tooth_reference' => '',
            'impression_type' => '',
            'antagonist_info' => '',
            'shade' => '',
            'sent_date' => ClinicClock::today()->toDateString(),
            'expected_date' => '',
            'received_date' => '',
            'cost' => '',
            'notes' => '',
        ];
        $this->patientSearch = '';
    }

    public function openCreate(): void
    {
        $this->authorizeManage();
        $this->editingId = null;
        $this->resetForm();
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function startEdit(int $id): void
    {
        $this->authorizeManage();
        $order = LabOrder::query()->findOrFail($id);

        $this->editingId = $order->id;
        $this->form = [
            'patient_id' => (string) $order->patient_id,
            'lab_contact_id' => (string) $order->lab_contact_id,
            'work_type' => $order->work_type->value,
            'tooth_reference' => (string) $order->tooth_reference,
            'impression_type' => (string) $order->impression_type?->value,
            'antagonist_info' => (string) $order->antagonist_info,
            'shade' => (string) $order->shade,
            'sent_date' => $order->sent_date->toDateString(),
            'expected_date' => (string) $order->expected_date?->toDateString(),
            'received_date' => (string) $order->received_date?->toDateString(),
            'cost' => $order->cost !== null ? (string) $order->cost : '',
            'notes' => (string) $order->notes,
        ];
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function cancelForm(): void
    {
        $this->showForm = false;
        $this->editingId = null;
        $this->resetErrorBag();
        $this->resetForm();
    }

    public function pickPatient(int $id): void
    {
        $this->form['patient_id'] = (string) Patient::query()->findOrFail($id)->id;
        $this->patientSearch = '';
    }

    public function clearPickedPatient(): void
    {
        $this->form['patient_id'] = '';
    }

    public function save(LabOrderService $orders): void
    {
        $this->authorizeManage();
        $this->resetErrorBag();

        try {
            if ($this->editingId !== null) {
                $data = $this->form;
                unset($data['patient_id'], $data['sent_date']);
                $orders->update(LabOrder::query()->findOrFail($this->editingId), $data);
            } else {
                $data = $this->form;
                unset($data['received_date']);
                $orders->create($data);
            }
        } catch (ValidationException $e) {
            $this->setErrorBag(collect($e->errors())->mapWithKeys(fn (array $m, string $k) => ['form.'.$k => $m])->all());

            return;
        }

        $message = $this->editingId !== null ? 'Orden actualizada.' : 'Orden registrada como «Enviada».';
        $this->cancelForm();
        session()->flash('status', $message);
    }

    public function setStatus(int $id, string $status, LabOrderService $orders): void
    {
        $this->authorizeManage();
        $order = LabOrder::query()->findOrFail($id);

        try {
            $order = $orders->changeStatus($order, $status);
        } catch (ValidationException $e) {
            session()->flash('error', collect($e->errors())->flatten()->first());

            return;
        }

        session()->flash('status', 'Estado cambiado a «'.$order->status->label().'».');
    }

    public function clearFilters(): void
    {
        $this->patientId = null;
        $this->labId = '';
        $this->status = '';
        $this->search = '';
        $this->resetPage();
    }

    public function with(): array
    {
        $canManage = (bool) auth()->user()?->can('lab_orders.manage');
        $statusFilter = LabOrderStatus::tryFrom($this->status);
        $search = trim($this->search);

        // Base filtrada por paciente/laboratorio/búsqueda; el estado se aplica aparte para que los totales por estado sigan visibles.
        $base = fn () => LabOrder::query()
            ->when($this->patientId !== null, fn ($q) => $q->where('patient_id', $this->patientId))
            ->when(ctype_digit($this->labId), fn ($q) => $q->where('lab_contact_id', (int) $this->labId))
            ->when($search !== '', fn ($q) => $q->whereIn('patient_id', Patient::query()->search($search)->select('id')));

        $orders = $base()
            ->when($statusFilter !== null, fn ($q) => $q->where('status', $statusFilter->value))
            ->with(['patient:id,first_names,paternal_surname,maternal_surname,clinical_record_number', 'lab:id,name,is_active'])
            ->orderByDesc('sent_date')->orderByDesc('id')
            ->paginate(20);

        $countsByStatus = $base()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $overdue = $base()->open()->whereNotNull('expected_date')->where('expected_date', '<', ClinicClock::today()->toDateString())->count();
        $costSum = (string) ($base()
            ->when($statusFilter !== null, fn ($q) => $q->where('status', $statusFilter->value))
            ->where('status', '!=', LabOrderStatus::Cancelled->value)
            ->sum('cost') ?? '0');

        $labs = Contact::query()->labs()
            ->where(fn ($q) => $q->where('is_active', true)->when($this->editingId !== null && ctype_digit($this->form['lab_contact_id'] ?? ''), fn ($q2) => $q2->orWhere('id', (int) $this->form['lab_contact_id'])))
            ->orderBy('name')->get(['id', 'name', 'is_active']);

        $patientTerm = trim($this->patientSearch);

        return [
            'orders' => $orders,
            'statuses' => LabOrderStatus::cases(),
            'workTypes' => LabWorkType::cases(),
            'impressionTypes' => LabImpressionType::cases(),
            'shades' => LabOrder::SHADES,
            'countsByStatus' => $countsByStatus,
            'totalCount' => (int) $countsByStatus->sum(),
            'overdue' => $overdue,
            'costTotal' => MoneyFormatter::format($costSum),
            'labs' => $labs,
            'filterLabs' => Contact::query()->labs()->orderBy('name')->get(['id', 'name', 'is_active']),
            'filterPatient' => $this->patientId !== null ? Patient::query()->find($this->patientId) : null,
            'pickedPatient' => ctype_digit($this->form['patient_id'] ?? '') ? Patient::query()->find((int) $this->form['patient_id']) : null,
            'patientResults' => mb_strlen($patientTerm) >= 2 ? Patient::query()->search($patientTerm)->orderBy('paternal_surname')->orderBy('first_names')->limit(8)->get(['id', 'first_names', 'paternal_surname', 'maternal_surname', 'clinical_record_number']) : collect(),
            'canManage' => $canManage,
            'canSeeContacts' => (bool) auth()->user()?->can('contacts.view'),
            'hasFilters' => $this->patientId !== null || $this->labId !== '' || $this->status !== '' || $search !== '',
        ];
    }
}; ?>

<div>
    <x-page-header title="Laboratorio" subtitle="Trabajos encargados a laboratorios externos por paciente: envío, fecha prevista, recepción, estado y costo.">
        <x-slot:actions>
            @if ($canSeeContacts)
                <a href="{{ route('contacts.index') }}" wire:navigate class="btn-outline">Directorio de laboratorios</a>
            @endif
            @if ($canManage)
                <button type="button" class="btn-primary" wire:click="openCreate" data-testid="nueva-orden">Nueva orden</button>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if (session('status'))
        <p class="mb-4 rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif
    @if (session('error'))
        <p class="mb-4 rounded-lg border border-danger bg-danger-50 px-4 py-3 text-sm text-danger" role="alert">{{ session('error') }}</p>
    @endif

    <section class="card mb-4 p-4" aria-labelledby="resumen-lab-titulo" data-testid="resumen-laboratorio">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h2 id="resumen-lab-titulo" class="text-sm font-semibold text-ink">Resumen</h2>
                <p class="mt-1 text-2xl font-bold tabular-nums text-ink" data-testid="total-ordenes">{{ $totalCount }} {{ $totalCount === 1 ? 'orden' : 'órdenes' }}</p>
                @if ($overdue > 0)
                    <p class="mt-1 text-sm text-danger" data-testid="ordenes-atrasadas"><i class="ph ph-warning" aria-hidden="true"></i> {{ $overdue }} {{ $overdue === 1 ? 'pendiente pasó' : 'pendientes pasaron' }} su fecha prevista</p>
                @endif
            </div>
            <div class="text-right">
                <h2 class="text-sm font-semibold text-ink">Costo de laboratorio</h2>
                <p class="mt-1 text-2xl font-bold tabular-nums text-ink" data-testid="costo-total">{{ $costTotal }}</p>
                <p class="text-xs text-mute">Órdenes no canceladas con los filtros actuales</p>
            </div>
        </div>
        <ul class="mt-3 flex flex-wrap gap-2" aria-label="Órdenes por estado">
            @foreach ($statuses as $option)
                <li>
                    <button type="button" wire:click="$set('status', '{{ $status === $option->value ? '' : $option->value }}')"
                            @class(['rounded-full border px-3 py-1 text-xs', 'border-accent bg-accent-50 text-accent font-semibold' => $status === $option->value, 'border-line text-ink-2 hover:border-accent' => $status !== $option->value])
                            aria-pressed="{{ $status === $option->value ? 'true' : 'false' }}">
                        {{ $option->label() }}: <span class="tabular-nums">{{ (int) ($countsByStatus[$option->value] ?? 0) }}</span>
                    </button>
                </li>
            @endforeach
        </ul>
    </section>

    @if ($canManage && $showForm)
        <form wire:submit="save" class="card mb-4 grid gap-3 p-4 sm:grid-cols-2 nav:grid-cols-4" aria-label="{{ $editingId !== null ? 'Editar orden de laboratorio' : 'Nueva orden de laboratorio' }}" novalidate>
            <div class="flex flex-wrap items-center justify-between gap-2 sm:col-span-2 nav:col-span-4">
                <p class="text-sm font-semibold text-ink">{{ $editingId !== null ? 'Editar orden' : 'Nueva orden de laboratorio' }}</p>
                <button type="button" class="btn-ghost text-sm" wire:click="cancelForm">Cancelar</button>
            </div>

            @if ($labs->isEmpty())
                <p class="rounded-lg border border-line bg-card px-3 py-2 text-sm text-mute sm:col-span-2 nav:col-span-4">
                    Aún no hay laboratorios en el directorio.
                    @if ($canSeeContacts)<a href="{{ route('contacts.index') }}" wire:navigate class="text-accent underline">Registra uno</a> para poder enviarle trabajos.@endif
                </p>
            @endif

            <div class="sm:col-span-2">
                @if ($editingId !== null || $pickedPatient)
                    <span class="field-label">Paciente</span>
                    <div class="flex items-center gap-2 py-2 text-sm text-ink">
                        <span class="font-medium" data-testid="paciente-elegido">{{ $pickedPatient?->full_name ?? '—' }}</span>
                        @if ($pickedPatient?->clinical_record_number)<span class="text-xs text-mute">{{ $pickedPatient->clinical_record_number }}</span>@endif
                        @if ($editingId === null)
                            <button type="button" class="btn-ghost text-xs" wire:click="clearPickedPatient">Cambiar</button>
                        @endif
                    </div>
                @else
                    <x-input name="form.patient_id" id="patient-search" label="Paciente" placeholder="Nombre, DNI o celular" autocomplete="off" wire:model.live.debounce.300ms="patientSearch" />
                    @if ($patientResults->isNotEmpty())
                        <ul class="mt-1 max-h-48 overflow-y-auto rounded-lg border border-line bg-card text-sm" role="listbox" aria-label="Pacientes encontrados">
                            @foreach ($patientResults as $result)
                                <li wire:key="pr-{{ $result->id }}">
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
            </div>

            <x-select name="form.lab_contact_id" label="Laboratorio" wire:model="form.lab_contact_id" placeholder="Elige un laboratorio">
                @foreach ($labs as $lab)
                    <option value="{{ $lab->id }}">{{ $lab->name }}{{ $lab->is_active ? '' : ' (inactivo)' }}</option>
                @endforeach
            </x-select>
            <x-select name="form.work_type" label="Trabajo" wire:model="form.work_type" :placeholder="null">
                @foreach ($workTypes as $option)
                    <option value="{{ $option->value }}">{{ $option->label() }}</option>
                @endforeach
            </x-select>

            <x-input name="form.tooth_reference" label="Piezas" hint="Ej.: 1.6 o 2.1–2.3 (FDI)." wire:model="form.tooth_reference" />
            <x-select name="form.impression_type" label="Impresión" wire:model="form.impression_type" placeholder="Sin indicar">
                @foreach ($impressionTypes as $option)
                    <option value="{{ $option->value }}">{{ $option->label() }}</option>
                @endforeach
            </x-select>
            <x-select name="form.shade" label="Color (VITA)" wire:model="form.shade" placeholder="Sin indicar">
                @foreach ($shades as $shade)
                    <option value="{{ $shade }}">{{ $shade }}</option>
                @endforeach
            </x-select>
            <x-money name="form.cost" label="Costo" hint="Opcional. Lo que cobra el laboratorio." wire:model="form.cost" />

            <div class="sm:col-span-2">
                <x-input name="form.antagonist_info" label="Antagonista" hint="Opcional. Qué se envía de la arcada opuesta." wire:model="form.antagonist_info" />
            </div>
            @if ($editingId === null)
                <x-date name="form.sent_date" label="Fecha de envío" wire:model="form.sent_date" />
            @else
                <div>
                    <span class="field-label">Fecha de envío</span>
                    <p class="py-2 text-sm text-ink">{{ \Illuminate\Support\Carbon::parse($form['sent_date'])->format('d/m/Y') }}</p>
                </div>
            @endif
            <x-date name="form.expected_date" label="Fecha prevista" wire:model="form.expected_date" />
            @if ($editingId !== null)
                <x-date name="form.received_date" label="Fecha de recepción" hint="Se completa sola al marcar «Recibida»." wire:model="form.received_date" />
            @endif

            <div @class(['sm:col-span-2', 'nav:col-span-3' => $editingId === null, 'nav:col-span-2' => $editingId !== null])>
                <x-textarea name="form.notes" label="Indicaciones" rows="2" hint="Opcional." wire:model="form.notes" />
            </div>
            <div class="flex flex-col justify-end">
                <button type="submit" class="btn-primary w-full" data-testid="guardar-orden">{{ $editingId !== null ? 'Guardar cambios' : 'Registrar envío' }}</button>
            </div>
        </form>
    @endif

    <form class="card mb-4 grid gap-3 p-4 sm:grid-cols-2 nav:grid-cols-4 nav:items-end" role="search" aria-label="Filtrar órdenes de laboratorio" novalidate>
        @if ($filterPatient)
            <div>
                <span class="field-label">Paciente</span>
                <div class="flex items-center gap-2 py-2 text-sm text-ink">
                    <span class="font-medium" data-testid="filtro-paciente">{{ $filterPatient->full_name }}</span>
                    <button type="button" class="btn-ghost text-xs" wire:click="$set('patientId', null)">Quitar</button>
                </div>
            </div>
        @else
            <x-input name="search" label="Buscar paciente" placeholder="Nombre, DNI o celular" wire:model.live.debounce.300ms="search" />
        @endif
        <x-select name="labId" label="Laboratorio" wire:model.live="labId" :placeholder="null">
            <option value="">Todos los laboratorios</option>
            @foreach ($filterLabs as $lab)
                <option value="{{ $lab->id }}">{{ $lab->name }}{{ $lab->is_active ? '' : ' (inactivo)' }}</option>
            @endforeach
        </x-select>
        <x-select name="status" label="Estado" wire:model.live="status" :placeholder="null">
            <option value="">Todos los estados</option>
            @foreach ($statuses as $option)
                <option value="{{ $option->value }}">{{ $option->label() }}</option>
            @endforeach
        </x-select>
        <div class="flex items-center pb-1">
            @if ($hasFilters)
                <button type="button" class="btn-ghost text-sm" wire:click="clearFilters">Limpiar filtros</button>
            @endif
        </div>
    </form>

    @if ($orders->isEmpty())
        <div class="card mb-4">
            <x-empty-state icon="ph-flask" title="No hay órdenes de laboratorio con estos filtros">
                @if ($canManage)
                    Registra un envío con «Nueva orden» o cambia los filtros.
                @else
                    Prueba con otros filtros.
                @endif
            </x-empty-state>
        </div>
    @else
        <div class="card mb-4 overflow-x-auto">
            <table class="w-full min-w-[980px] text-left text-sm">
                <caption class="sr-only">Órdenes de laboratorio</caption>
                <thead class="border-b border-line text-xs uppercase tracking-wide text-mute">
                    <tr>
                        <th scope="col" class="px-4 py-3 font-medium">Paciente</th>
                        <th scope="col" class="px-4 py-3 font-medium">Laboratorio</th>
                        <th scope="col" class="px-4 py-3 font-medium">Trabajo</th>
                        <th scope="col" class="px-4 py-3 font-medium">Envío</th>
                        <th scope="col" class="px-4 py-3 font-medium">Prevista</th>
                        <th scope="col" class="px-4 py-3 font-medium">Recibida</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium">Costo</th>
                        <th scope="col" class="px-4 py-3 font-medium">Estado</th>
                        <th scope="col" class="px-4 py-3"><span class="sr-only">Acciones</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($orders as $order)
                        @php($late = $order->isOverdue())
                        <tr class="border-t border-line" wire:key="order-{{ $order->id }}" data-testid="orden-{{ $order->id }}">
                            <td class="px-4 py-3">
                                @if ($order->patient)
                                    <a href="{{ route('patients.show', $order->patient) }}" wire:navigate class="font-medium text-ink hover:text-accent">{{ $order->patient->full_name }}</a>
                                    <p class="text-xs text-mute">{{ $order->patient->clinical_record_number }}</p>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="px-4 py-3">{{ $order->lab?->name ?? '—' }}</td>
                            <td class="px-4 py-3">
                                <span class="text-ink">{{ $order->work_type->label() }}</span>
                                @if ($order->tooth_reference || $order->shade)
                                    <p class="text-xs text-mute">{{ collect([$order->tooth_reference ? 'Piezas '.$order->tooth_reference : null, $order->shade ? 'Color '.$order->shade : null])->filter()->implode(' · ') }}</p>
                                @endif
                                @if ($order->notes)
                                    <p class="max-w-xs truncate text-xs text-mute" title="{{ $order->notes }}">{{ $order->notes }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3 tabular-nums">{{ $order->sent_date->format('d/m/Y') }}</td>
                            <td @class(['px-4 py-3 tabular-nums', 'font-semibold text-danger' => $late])>
                                {{ $order->expected_date?->format('d/m/Y') ?? '—' }}
                                @if ($late)<span class="sr-only">(atrasada)</span>@endif
                            </td>
                            <td class="px-4 py-3 tabular-nums">{{ $order->received_date?->format('d/m/Y') ?? '—' }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $order->cost !== null ? MoneyFormatter::format($order->cost) : '—' }}</td>
                            <td class="px-4 py-3">
                                @if ($canManage)
                                    <label for="estado-{{ $order->id }}" class="sr-only">Estado de la orden</label>
                                    <select id="estado-{{ $order->id }}" class="field py-1 pr-9 text-sm" wire:change="setStatus({{ $order->id }}, $event.target.value)" data-testid="estado-{{ $order->id }}">
                                        @foreach ($statuses as $option)
                                            <option value="{{ $option->value }}" @selected($order->status === $option)>{{ $option->label() }}</option>
                                        @endforeach
                                    </select>
                                @else
                                    <x-badge-status :status="$order->status" />
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                @if ($canManage)
                                    <button type="button" class="btn-ghost text-sm" wire:click="startEdit({{ $order->id }})">Editar</button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mb-4">{{ $orders->links() }}</div>
    @endif
</div>

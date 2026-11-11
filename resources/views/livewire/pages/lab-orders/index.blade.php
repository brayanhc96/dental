<?php

use App\Enums\LabImpressionType;
use App\Enums\LabOrderStatus;
use App\Enums\LabWorkType;
use App\Exceptions\DomainRuleException;
use App\Models\ExternalContact;
use App\Models\LabOrder;
use App\Models\Patient;
use App\Models\TreatmentPlan;
use App\Services\LabOrderService;
use App\Support\ClinicClock;
use App\Support\MoneyFormatter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    #[Url]
    public string $status = '';

    #[Url]
    public string $lab = '';

    #[Url]
    public bool $overdue = false;

    #[Url]
    public string $patientSearch = '';

    public bool $showForm = false;

    public ?int $editId = null;

    public ?int $patientId = null;

    public ?int $externalContactId = null;

    public string $workType = 'crown';

    public string $toothReference = '';

    public string $material = '';

    public string $shade = '';

    public string $impressionType = '';

    public string $sentDate = '';

    public string $promisedDate = '';

    public string $cost = '';

    public string $notes = '';

    public ?int $treatmentPlanId = null;

    public string $orderStatus = 'draft';

    public function mount(LabOrderService $service): void
    {
        abort_unless(auth()->user()?->can('lab_orders.view'), 403);
        if ($this->sentDate === '') {
            $this->sentDate = ClinicClock::today()->toDateString();
        }
    }

    public function updatingStatus(): void
    {
        $this->resetPage();
    }

    public function updatingLab(): void
    {
        $this->resetPage();
    }

    public function updatingOverdue(): void
    {
        $this->resetPage();
    }

    public function updatingPatientSearch(): void
    {
        $this->resetPage();
    }

    public function openCreate(): void
    {
        abort_unless(auth()->user()?->can('lab_orders.manage'), 403);
        $this->resetForm();
        $this->showForm = true;
    }

    public function startEdit(int $id): void
    {
        abort_unless(auth()->user()?->can('lab_orders.manage'), 403);
        $order = LabOrder::query()->findOrFail($id);
        $this->editId = $order->id;
        $this->patientId = $order->patient_id;
        $this->externalContactId = $order->external_contact_id;
        $this->workType = $order->work_type->value;
        $this->toothReference = $order->tooth_reference ?? '';
        $this->material = $order->material ?? '';
        $this->shade = $order->shade ?? '';
        $this->impressionType = $order->impression_type?->value ?? '';
        $this->sentDate = $order->sent_date?->toDateString() ?? '';
        $this->promisedDate = $order->promised_date?->toDateString() ?? '';
        $this->cost = $order->cost !== null ? (string) $order->cost : '';
        $this->notes = $order->notes ?? '';
        $this->treatmentPlanId = $order->treatment_plan_id;
        $this->orderStatus = $order->status->value;
        $this->showForm = true;
    }

    public function resetForm(): void
    {
        $this->editId = null;
        $this->patientId = null;
        $this->externalContactId = null;
        $this->workType = LabWorkType::Crown->value;
        $this->toothReference = '';
        $this->material = '';
        $this->shade = '';
        $this->impressionType = '';
        $this->sentDate = ClinicClock::today()->toDateString();
        $this->promisedDate = '';
        $this->cost = '';
        $this->notes = '';
        $this->treatmentPlanId = null;
        $this->orderStatus = LabOrderStatus::Draft->value;
        $this->resetErrorBag();
    }

    public function save(LabOrderService $orders): void
    {
        abort_unless(auth()->user()?->can('lab_orders.manage'), 403);
        try {
            $payload = [
                'patient_id' => (int) $this->patientId,
                'external_contact_id' => (int) $this->externalContactId,
                'work_type' => $this->workType,
                'tooth_reference' => $this->toothReference,
                'material' => $this->material,
                'shade' => $this->shade,
                'impression_type' => $this->impressionType !== '' ? $this->impressionType : null,
                'sent_date' => $this->sentDate !== '' ? $this->sentDate : null,
                'promised_date' => $this->promisedDate !== '' ? $this->promisedDate : null,
                'cost' => $this->cost !== '' ? $this->cost : null,
                'notes' => $this->notes,
                'treatment_plan_id' => $this->treatmentPlanId,
                'status' => $this->orderStatus,
            ];
            if ($this->editId) {
                $order = LabOrder::query()->findOrFail($this->editId);
                $orders->update($order, $payload, auth()->user());
                session()->flash('status', 'Orden actualizada.');
            } else {
                $orders->create($payload, auth()->user());
                session()->flash('status', 'Orden registrada.');
            }
            $this->showForm = false;
            $this->resetForm();
        } catch (DomainRuleException $e) {
            $this->addError('form', $e->getMessage());
        }
    }

    public function advanceStatus(int $id, string $status, LabOrderService $orders): void
    {
        abort_unless(auth()->user()?->can('lab_orders.manage'), 403);
        try {
            $order = LabOrder::query()->findOrFail($id);
            $next = LabOrderStatus::from($status);
            $orders->transition($order, $next, auth()->user());
            session()->flash('status', 'Estado actualizado a '.$next->label().'.');
        } catch (DomainRuleException $e) {
            $this->addError('form', $e->getMessage());
        }
    }

    public function with(LabOrderService $service): array
    {
        $today = ClinicClock::today();
        $query = $service->baseQuery()
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->when($this->lab !== '', fn ($q) => $q->where('external_contact_id', (int) $this->lab))
            ->when($this->overdue, fn ($q) => $q
                ->whereIn('status', array_map(fn (LabOrderStatus $s) => $s->value, LabOrderStatus::tracking()))
                ->whereNotNull('promised_date')
                ->whereDate('promised_date', '<', $today))
            ->when($this->patientSearch !== '', function ($q) {
                $q->whereHas('patient', fn ($p) => $p->search($this->patientSearch));
            })
            ->orderByDesc('sent_date')
            ->orderByDesc('id');

        return [
            'orders' => $query->paginate(20),
            'labs' => ExternalContact::query()->where('is_active', true)->orderBy('name')->get(),
            'overdueCount' => $service->overdueCount((int) auth()->user()->clinic_id),
            'canManage' => auth()->user()?->can('lab_orders.manage') ?? false,
            'patientOptions' => Patient::query()->orderBy('paternal_surname')->limit(200)->get(['id', 'first_names', 'paternal_surname', 'clinical_record_number']),
            'planOptions' => $this->patientId
                ? TreatmentPlan::query()->where('patient_id', $this->patientId)->orderByDesc('id')->get(['id', 'title'])
                : collect(),
        ];
    }
}; ?>

<div>
    <x-page-header title="Órdenes de laboratorio" subtitle="Seguimiento de trabajos enviados a laboratorio.">
        <x-slot:actions>
            @if ($canManage)
                <a href="{{ route('lab-orders.contacts') }}" wire:navigate class="btn-outline">Laboratorios</a>
                <button type="button" wire:click="openCreate" class="btn-primary">Nueva orden</button>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if ($overdueCount > 0)
        <div class="mb-4 rounded-lg border border-danger/40 bg-danger/5 px-4 py-3 text-sm text-ink" role="alert">
            <strong>{{ $overdueCount }}</strong> {{ $overdueCount === 1 ? 'orden atrasada' : 'órdenes atrasadas' }} según la fecha prometida.
            @if (! $overdue)
                <button type="button" wire:click="$set('overdue', true)" class="ml-2 text-accent underline">Ver solo atrasadas</button>
            @endif
        </div>
    @endif

    @if (session('status'))
        <p class="mb-4 rounded-lg border border-line bg-surface px-4 py-2 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif
    <x-input-error :messages="$errors->get('form')" class="mb-4" />

    <div class="mb-4 flex flex-wrap gap-2">
        <x-select wire:model.live="status" name="status" label="Estado" placeholder="Todos">
            @foreach (LabOrderStatus::cases() as $option)
                <option value="{{ $option->value }}">{{ $option->label() }}</option>
            @endforeach
        </x-select>
        <x-select wire:model.live="lab" name="lab" label="Laboratorio" placeholder="Todos">
            @foreach ($labs as $labOption)
                <option value="{{ $labOption->id }}">{{ $labOption->name }}</option>
            @endforeach
        </x-select>
        <x-input wire:model.live.debounce.300ms="patientSearch" name="patientSearch" label="Paciente" placeholder="Buscar por nombre o HC" class="min-w-[14rem]" />
        <label class="flex items-end gap-2 pb-2 text-sm text-ink">
            <input type="checkbox" wire:model.live="overdue" class="rounded border-line text-accent focus:ring-accent" />
            Solo atrasadas
        </label>
    </div>

    @if ($showForm && $canManage)
        <section class="card mb-4 p-5">
            <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-mute">{{ $editId ? 'Editar orden' : 'Nueva orden' }}</h2>
            <form wire:submit="save" class="grid gap-3 nav:grid-cols-2">
                <x-select wire:model.live="patientId" name="patientId" label="Paciente" required placeholder="Seleccionar">
                    @foreach ($patientOptions as $p)
                        <option value="{{ $p->id }}">{{ $p->full_name }} · {{ $p->clinical_record_number }}</option>
                    @endforeach
                </x-select>
                <x-select wire:model="externalContactId" name="externalContactId" label="Laboratorio" required placeholder="Seleccionar">
                    @foreach ($labs as $labOption)
                        <option value="{{ $labOption->id }}">{{ $labOption->name }}</option>
                    @endforeach
                </x-select>
                <x-select wire:model="workType" name="workType" label="Tipo de trabajo" required>
                    @foreach (LabWorkType::cases() as $type)
                        <option value="{{ $type->value }}">{{ $type->label() }}</option>
                    @endforeach
                </x-select>
                <x-select wire:model="orderStatus" name="orderStatus" label="Estado">
                    @foreach (LabOrderStatus::cases() as $st)
                        <option value="{{ $st->value }}">{{ $st->label() }}</option>
                    @endforeach
                </x-select>
                <x-input wire:model="toothReference" name="toothReference" label="Pieza(s)" placeholder="Ej. 1.6, 2.1-2.3" />
                <x-input wire:model="material" name="material" label="Material" />
                <x-input wire:model="shade" name="shade" label="Color / tono" />
                <x-select wire:model="impressionType" name="impressionType" label="Impresión" placeholder="—">
                    @foreach (LabImpressionType::cases() as $imp)
                        <option value="{{ $imp->value }}">{{ $imp->label() }}</option>
                    @endforeach
                </x-select>
                <x-input wire:model="sentDate" name="sentDate" label="Fecha de envío" type="date" />
                <x-input wire:model="promisedDate" name="promisedDate" label="Fecha prometida" type="date" />
                <x-input wire:model="cost" name="cost" label="Costo (S/)" inputmode="decimal" />
                <x-select wire:model="treatmentPlanId" name="treatmentPlanId" label="Plan de tratamiento" placeholder="Sin enlace">
                    @foreach ($planOptions as $plan)
                        <option value="{{ $plan->id }}">#{{ $plan->id }} — {{ $plan->title }}</option>
                    @endforeach
                </x-select>
                <div class="nav:col-span-2">
                    <x-textarea wire:model="notes" name="notes" label="Notas" rows="2" />
                </div>
                <div class="flex gap-2 nav:col-span-2">
                    <button type="submit" class="btn-primary">Guardar</button>
                    <button type="button" wire:click="$set('showForm', false)" class="btn-outline">Cerrar</button>
                </div>
            </form>
        </section>
    @endif

    <div class="card overflow-x-auto p-0">
        <table class="w-full min-w-[900px] text-left text-sm">
            <caption class="sr-only">Órdenes de laboratorio</caption>
            <thead class="border-b border-line bg-surface text-mute">
                <tr>
                    <th class="px-4 py-3">Paciente</th>
                    <th class="px-4 py-3">Trabajo</th>
                    <th class="px-4 py-3">Laboratorio</th>
                    <th class="px-4 py-3">Prometida</th>
                    <th class="px-4 py-3">Estado</th>
                    <th class="px-4 py-3">Costo</th>
                    <th class="px-4 py-3 text-right">Acciones</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-line">
                @forelse ($orders as $order)
                    <tr wire:key="order-{{ $order->id }}" @class(['bg-danger/5' => $order->isOverdue()])>
                        <td class="px-4 py-3">
                            <a href="{{ route('patients.show', [$order->patient, 'tab' => 'laboratorio']) }}" wire:navigate class="font-medium text-accent">{{ $order->patient->full_name }}</a>
                        </td>
                        <td class="px-4 py-3">{{ $order->work_type->label() }}<span class="text-mute"> · {{ $order->tooth_reference ?: '—' }}</span></td>
                        <td class="px-4 py-3">{{ $order->laboratory->name }}</td>
                        <td class="px-4 py-3 tabular-nums">{{ $order->promised_date?->format('d/m/Y') ?? '—' }}</td>
                        <td class="px-4 py-3">{{ $order->status->label() }}</td>
                        <td class="px-4 py-3 tabular-nums">{{ $order->cost !== null ? MoneyFormatter::format($order->cost) : '—' }}</td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('lab-orders.pdf', $order) }}" class="btn-ghost text-xs" target="_blank" rel="noopener">PDF</a>
                            @if ($canManage)
                                <button type="button" wire:click="startEdit({{ $order->id }})" class="btn-ghost text-xs">Editar</button>
                                @if ($order->status === App\Enums\LabOrderStatus::Sent)
                                    <button type="button" wire:click="advanceStatus({{ $order->id }}, 'in_progress')" class="btn-ghost text-xs">En proceso</button>
                                @elseif ($order->status === App\Enums\LabOrderStatus::InProgress)
                                    <button type="button" wire:click="advanceStatus({{ $order->id }}, 'received')" class="btn-ghost text-xs">Recibida</button>
                                @elseif ($order->status === App\Enums\LabOrderStatus::Received)
                                    <button type="button" wire:click="advanceStatus({{ $order->id }}, 'installed')" class="btn-ghost text-xs">Instalada</button>
                                @endif
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-8 text-center text-mute">No hay órdenes con estos filtros.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $orders->links() }}</div>
</div>

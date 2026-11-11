<?php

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
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

new class extends Component
{
    #[Locked]
    public int $patientId = 0;

    public bool $showForm = false;

    public ?int $externalContactId = null;

    public string $workType = 'crown';

    public string $toothReference = '';

    public string $material = '';

    public string $shade = '';

    public string $sentDate = '';

    public string $promisedDate = '';

    public string $cost = '';

    public string $notes = '';

    public ?int $treatmentPlanId = null;

    public function mount(int $patientId): void
    {
        abort_unless(auth()->user()?->can('lab_orders.view'), 403);
        $this->patientId = $patientId;
        $this->sentDate = ClinicClock::today()->toDateString();
    }

    public function openForm(): void
    {
        abort_unless(auth()->user()?->can('lab_orders.manage'), 403);
        $this->showForm = true;
    }

    public function save(LabOrderService $orders): void
    {
        abort_unless(auth()->user()?->can('lab_orders.manage'), 403);
        try {
            $orders->create([
                'patient_id' => $this->patientId,
                'external_contact_id' => (int) $this->externalContactId,
                'work_type' => $this->workType,
                'tooth_reference' => $this->toothReference,
                'material' => $this->material,
                'shade' => $this->shade,
                'sent_date' => $this->sentDate !== '' ? $this->sentDate : null,
                'promised_date' => $this->promisedDate !== '' ? $this->promisedDate : null,
                'cost' => $this->cost !== '' ? $this->cost : null,
                'notes' => $this->notes,
                'treatment_plan_id' => $this->treatmentPlanId,
                'status' => LabOrderStatus::Draft->value,
            ], auth()->user());
            $this->showForm = false;
            $this->reset(['externalContactId', 'toothReference', 'material', 'shade', 'promisedDate', 'cost', 'notes', 'treatmentPlanId']);
            session()->flash('lab_status', 'Orden creada en borrador.');
        } catch (DomainRuleException $e) {
            $this->addError('form', $e->getMessage());
        }
    }

    public function with(LabOrderService $service): array
    {
        return [
            'patient' => Patient::query()->findOrFail($this->patientId),
            'orders' => LabOrder::query()->where('patient_id', $this->patientId)->with('laboratory')->orderByDesc('id')->get(),
            'labs' => ExternalContact::query()->where('is_active', true)->orderBy('name')->get(),
            'plans' => TreatmentPlan::query()->where('patient_id', $this->patientId)->orderByDesc('id')->get(['id', 'title']),
            'canManage' => auth()->user()?->can('lab_orders.manage') ?? false,
        ];
    }
}; ?>

<div>
  <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-sm font-semibold uppercase tracking-wide text-mute">Órdenes de laboratorio</h2>
        @if ($canManage)
            <button type="button" wire:click="openForm" class="btn-primary text-sm">Nueva orden</button>
        @endif
    </div>

    @if (session('lab_status'))
        <p class="mb-3 text-sm text-ink" role="status">{{ session('lab_status') }}</p>
    @endif
    <x-input-error :messages="$errors->get('form')" class="mb-3" />

    @if ($showForm && $canManage)
        <form wire:submit="save" class="card mb-4 grid gap-3 p-4 nav:grid-cols-2">
            <x-select wire:model="externalContactId" name="externalContactId" label="Laboratorio" required placeholder="Seleccionar">
                @foreach ($labs as $lab)
                    <option value="{{ $lab->id }}">{{ $lab->name }}</option>
                @endforeach
            </x-select>
            <x-select wire:model="workType" name="workType" label="Tipo de trabajo" required>
                @foreach (LabWorkType::cases() as $type)
                    <option value="{{ $type->value }}">{{ $type->label() }}</option>
                @endforeach
            </x-select>
            <x-input wire:model="toothReference" name="toothReference" label="Pieza(s)" />
            <x-input wire:model="material" name="material" label="Material" />
            <x-input wire:model="shade" name="shade" label="Color" />
            <x-input wire:model="sentDate" name="sentDate" label="Envío" type="date" />
            <x-input wire:model="promisedDate" name="promisedDate" label="Prometida" type="date" />
            <x-input wire:model="cost" name="cost" label="Costo (S/)" />
            <x-select wire:model="treatmentPlanId" name="treatmentPlanId" label="Plan" placeholder="Sin enlace">
                @foreach ($plans as $plan)
                    <option value="{{ $plan->id }}">#{{ $plan->id }} — {{ $plan->title }}</option>
                @endforeach
            </x-select>
            <div class="nav:col-span-2">
                <x-textarea wire:model="notes" name="notes" label="Notas" rows="2" />
            </div>
            <div class="flex gap-2 nav:col-span-2">
                <button type="submit" class="btn-primary">Guardar borrador</button>
                <button type="button" wire:click="$set('showForm', false)" class="btn-outline">Cerrar</button>
            </div>
        </form>
    @endif

    <div class="card overflow-x-auto p-0">
        <table class="w-full min-w-[640px] text-left text-sm">
            <thead class="border-b border-line bg-surface text-mute">
                <tr><th class="px-3 py-2">Trabajo</th><th class="px-3 py-2">Lab</th><th class="px-3 py-2">Prometida</th><th class="px-3 py-2">Estado</th><th class="px-3 py-2">Costo</th><th class="px-3 py-2 text-right">PDF</th></tr>
            </thead>
            <tbody class="divide-y divide-line">
                @forelse ($orders as $order)
                    <tr @class(['bg-danger/5' => $order->isOverdue()])>
                        <td class="px-3 py-2">{{ $order->work_type->label() }} · {{ $order->tooth_reference ?: '—' }}</td>
                        <td class="px-3 py-2">{{ $order->laboratory->name }}</td>
                        <td class="px-3 py-2 tabular-nums">{{ $order->promised_date?->format('d/m/Y') ?? '—' }}</td>
                        <td class="px-3 py-2">{{ $order->status->label() }}</td>
                        <td class="px-3 py-2 tabular-nums">{{ $order->cost !== null ? MoneyFormatter::format($order->cost) : '—' }}</td>
                        <td class="px-3 py-2 text-right">
                            <a href="{{ route('lab-orders.pdf', $order) }}" class="text-accent text-xs" target="_blank" rel="noopener">Descargar</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-3 py-6 text-center text-mute">Sin órdenes para este paciente.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <p class="mt-2 text-xs text-mute">
        <a href="{{ route('lab-orders.index') }}" wire:navigate class="text-accent">Abrir listado global</a>
    </p>
</div>

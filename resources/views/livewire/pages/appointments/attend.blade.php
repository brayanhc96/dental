<?php

use App\Enums\AppointmentStatus;
use App\Enums\ClinicalNoteKind;
use App\Enums\DiagnosisType;
use App\Enums\TreatmentItemStatus;
use App\Exceptions\DomainRuleException;
use App\Models\Appointment;
use App\Models\Icd10Code;
use App\Models\TreatmentPlanItem;
use App\Services\AppointmentBookingService;
use App\Services\ClinicalNoteService;
use App\Services\TreatmentPlanService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

/**
 * Registrar atención (F1-20): evolución cifrada, procedimientos del plan marcados hechos y CIE-10 opcional.
 * Solo quien tiene clinical.view (odontólogo y admin) puede escribir; la recepción recibe 403.
 * No genera nada desde el odontograma.
 */
new #[Layout('layouts.app')] class extends Component
{
    #[Locked]
    public int $appointmentId = 0;

    public string $evolution = '';

    public string $icdCode = '';

    public string $dxType = 'presumptive';

    /** @var list<int> */
    public array $doneItems = [];

    public function mount(Appointment $appointment): void
    {
        $this->authorize('viewClinical', $appointment->patient);
        abort_if($appointment->status === AppointmentStatus::Completed, 404);

        $this->appointmentId = $appointment->id;
    }

    public function appointment(): Appointment
    {
        return Appointment::query()->with(['patient', 'dentist'])->findOrFail($this->appointmentId);
    }

    public function save(
        ClinicalNoteService $notes,
        TreatmentPlanService $plans,
        AppointmentBookingService $bookings,
    ): void {
        $this->authorize('viewClinical', $this->appointment()->patient);

        $validated = $this->validate([
            'evolution' => ['required', 'string', 'min:5', 'max:10000'],
            'icdCode' => ['nullable', 'string', 'max:7', Rule::exists('icd10_codes', 'code')],
            'dxType' => ['required', Rule::enum(DiagnosisType::class)],
            'doneItems' => ['array'],
            'doneItems.*' => ['integer'],
        ], [], [
            'evolution' => 'evolución', 'icdCode' => 'código CIE-10', 'dxType' => 'tipo de diagnóstico',
        ]);

        try {
            DB::transaction(function () use ($validated, $notes, $plans, $bookings): void {
                $appointment = Appointment::query()->whereKey($this->appointmentId)->lockForUpdate()->firstOrFail();

                if ($appointment->status !== AppointmentStatus::InChair) {
                    throw new DomainRuleException('Pasa la cita a «En atención» antes de registrar la atención.');
                }

                $note = $notes->write(
                    $appointment->patient,
                    ClinicalNoteKind::Evolution,
                    $validated['evolution'],
                    $appointment->id,
                );

                if (filled($validated['icdCode'] ?? null)) {
                    $notes->diagnose($note, $validated['icdCode'], DiagnosisType::from($validated['dxType']));
                }

                $ids = array_map('intval', $validated['doneItems'] ?? []);
                $items = TreatmentPlanItem::query()
                    ->whereIn('id', $ids)
                    ->whereHas('plan', fn ($q) => $q->where('patient_id', $appointment->patient_id))
                    ->get();

                foreach ($items as $item) {
                    DB::table('appointment_plan_items')->insertOrIgnore([
                        'clinic_id' => $appointment->clinic_id,
                        'appointment_id' => $appointment->id,
                        'treatment_plan_item_id' => $item->id,
                    ]);

                    if ($item->status !== TreatmentItemStatus::Done) {
                        $plans->setItemStatus($item, TreatmentItemStatus::Done, auth()->user());
                    }
                }

                $bookings->transition($appointment, AppointmentStatus::Completed);
            });
        } catch (DomainRuleException $exception) {
            $this->addError('form', $exception->getMessage());

            return;
        }

        session()->flash('status', 'Atención registrada y cita completada.');
        $this->redirect(route('patients.show', $this->appointment()->patient), navigate: true);
    }

    public function with(): array
    {
        $appointment = $this->appointment();

        return [
            'appointment' => $appointment,
            'items' => TreatmentPlanItem::query()
                ->with('plan:id,title,patient_id,status')
                ->whereIn('status', [TreatmentItemStatus::Pending->value, TreatmentItemStatus::Accepted->value])
                ->whereHas('plan', fn ($q) => $q->where('patient_id', $appointment->patient_id)->where('status', 'active'))
                ->orderBy('sort_order')
                ->get(),
            'dxTypes' => DiagnosisType::cases(),
        ];
    }
}; ?>

<div>
    <x-page-header title="Registrar atención" subtitle="{{ $appointment->patient?->full_name }} · {{ $appointment->patient?->clinical_record_number }}" :back="route('patients.show', $appointment->patient_id)" />

    @if (session('status'))
        <p class="mb-4 rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif

    @if ($appointment->status !== \App\Enums\AppointmentStatus::InChair)
        <div class="card p-5">
            <x-empty-state icon="ph-clock" title="La cita no está en atención">
                Estado actual: {{ $appointment->status->label() }}. Pásala a «En atención» desde la agenda para registrar la evolución.
            </x-empty-state>
        </div>
    @else
        <form wire:submit="save" class="card space-y-5 p-5" novalidate>
            <x-form-error-summary />

            <div>
                <x-input name="evolution" label="Evolución" wire:model="evolution" hint="Texto clínico cifrado en la base de datos. Solo lo ve quien tiene historia clínica." />
            </div>

            <fieldset class="space-y-3">
                <legend class="text-sm font-semibold text-ink">Procedimientos realizados</legend>
                @if ($items->isEmpty())
                    <p class="text-sm text-mute">No hay ítems pendientes en planes activos. Puedes registrar la evolución sin procedimientos.</p>
                @else
                    <ul class="space-y-2">
                        @foreach ($items as $item)
                            <li>
                                <label class="flex items-start gap-3 rounded-lg border border-line p-3 text-sm text-ink">
                                    <input type="checkbox" value="{{ $item->id }}" wire:model="doneItems" class="mt-0.5 size-4">
                                    <span>
                                        <span class="font-semibold">{{ $item->description }}</span>
                                        <span class="block text-xs text-mute">Plan: {{ $item->plan?->title }}{{ $item->tooth_fdi ? ' · pieza '.$item->tooth_fdi : '' }}</span>
                                    </span>
                                </label>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </fieldset>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-input name="icdCode" label="Diagnóstico CIE-10 (opcional)" wire:model="icdCode" maxlength="7" hint="Código, por ejemplo K02.1." />
                <x-select name="dxType" label="Tipo de diagnóstico" wire:model="dxType" :placeholder="null">
                    @foreach ($dxTypes as $type)
                        <option value="{{ $type->value }}">{{ $type->label() }}</option>
                    @endforeach
                </x-select>
            </div>

            @error('form')
                <p class="rounded-lg border border-danger bg-danger-50 px-4 py-3 text-sm text-danger" role="alert">{{ $message }}</p>
            @enderror

            <div class="flex flex-wrap justify-end gap-2">
                <a href="{{ route('patients.show', $appointment->patient_id) }}" wire:navigate class="btn-outline">Cancelar</a>
                <button type="submit" class="btn-primary" wire:loading.attr="disabled">Guardar atención y completar cita</button>
            </div>
        </form>
    @endif
</div>

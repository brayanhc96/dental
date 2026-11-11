<?php

namespace App\Services;

use App\Enums\LabOrderStatus;
use App\Exceptions\DomainRuleException;
use App\Models\ExternalContact;
use App\Models\LabOrder;
use App\Models\Patient;
use App\Models\TreatmentPlan;
use App\Models\TreatmentPlanItem;
use App\Models\User;
use App\Support\ClinicClock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class LabOrderService
{
    /**
     * @param  array{
     *     patient_id: int,
     *     external_contact_id: int,
     *     work_type: string,
     *     tooth_reference?: ?string,
     *     material?: ?string,
     *     shade?: ?string,
     *     impression_type?: ?string,
     *     antagonist_info?: ?string,
     *     sent_date?: ?string,
     *     promised_date?: ?string,
     *     cost?: ?string,
     *     notes?: ?string,
     *     treatment_plan_id?: ?int,
     *     treatment_plan_item_id?: ?int,
     *     status?: string,
     * }  $data
     */
    public function create(array $data, User $actor): LabOrder
    {
        $this->authorizeManage($actor);
        $patient = $this->patientInClinic((int) $data['patient_id'], (int) $actor->clinic_id);
        $this->laboratoryInClinic((int) $data['external_contact_id'], (int) $actor->clinic_id);
        $this->assertPlanLink($patient, $data);

        return DB::transaction(function () use ($data, $actor, $patient): LabOrder {
            $status = LabOrderStatus::tryFrom($data['status'] ?? LabOrderStatus::Draft->value)
                ?? LabOrderStatus::Draft;

            if ($status !== LabOrderStatus::Draft && empty($data['sent_date'])) {
                throw new DomainRuleException('Indica la fecha de envío antes de salir del borrador.');
            }

            return LabOrder::query()->create([
                'clinic_id' => $patient->clinic_id,
                'patient_id' => $patient->id,
                'external_contact_id' => (int) $data['external_contact_id'],
                'treatment_plan_id' => $data['treatment_plan_id'] ?? null,
                'treatment_plan_item_id' => $data['treatment_plan_item_id'] ?? null,
                'work_type' => $data['work_type'],
                'tooth_reference' => $this->nullIfEmpty($data['tooth_reference'] ?? null),
                'material' => $this->nullIfEmpty($data['material'] ?? null),
                'shade' => $this->nullIfEmpty($data['shade'] ?? null),
                'impression_type' => $data['impression_type'] ?? null,
                'antagonist_info' => $this->nullIfEmpty($data['antagonist_info'] ?? null),
                'status' => $status,
                'sent_date' => $data['sent_date'] ?? null,
                'promised_date' => $data['promised_date'] ?? null,
                'cost' => $this->nullIfEmpty($data['cost'] ?? null),
                'notes' => $this->nullIfEmpty($data['notes'] ?? null),
                'created_by' => $actor->id,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(LabOrder $order, array $data, User $actor): LabOrder
    {
        $this->authorizeManage($actor);
        abort_unless((int) $order->clinic_id === (int) $actor->clinic_id, 403);

        if ($order->status === LabOrderStatus::Cancelled || $order->status === LabOrderStatus::Installed) {
            throw new DomainRuleException('La orden ya está cerrada y no se puede editar.');
        }

        if (isset($data['external_contact_id'])) {
            $this->laboratoryInClinic((int) $data['external_contact_id'], (int) $actor->clinic_id);
        }

        if (isset($data['treatment_plan_id']) || isset($data['treatment_plan_item_id'])) {
            $this->assertPlanLink($order->patient, $data);
        }

        return DB::transaction(function () use ($order, $data): LabOrder {
            $oldStatus = $order->status;
            $payload = collect($data)->only([
                'external_contact_id', 'work_type', 'tooth_reference', 'material', 'shade',
                'impression_type', 'antagonist_info', 'sent_date', 'promised_date', 'received_date',
                'installed_date', 'cost', 'notes', 'treatment_plan_id', 'treatment_plan_item_id', 'status',
            ])->all();

            if (isset($payload['status'])) {
                $next = LabOrderStatus::tryFrom((string) $payload['status']);
                if ($next === null) {
                    throw new DomainRuleException('Estado de orden no válido.');
                }
                $payload['status'] = $next;
                $this->applyStatusSideEffects($order, $oldStatus, $next, $payload);
            }

            foreach (['tooth_reference', 'material', 'shade', 'antagonist_info', 'notes', 'cost'] as $nullable) {
                if (array_key_exists($nullable, $payload)) {
                    $payload[$nullable] = $this->nullIfEmpty($payload[$nullable]);
                }
            }

            $order->fill($payload);
            $order->save();

            return $order->refresh();
        });
    }

    public function transition(LabOrder $order, LabOrderStatus $status, User $actor): LabOrder
    {
        return $this->update($order, ['status' => $status->value], $actor);
    }

    public function overdueCount(?int $clinicId = null): int
    {
        $today = ClinicClock::today();

        return $this->baseQuery($clinicId)
            ->whereIn('status', array_map(fn (LabOrderStatus $s) => $s->value, LabOrderStatus::tracking()))
            ->whereNotNull('promised_date')
            ->whereDate('promised_date', '<', $today)
            ->count();
    }

    /**
     * @return Builder<LabOrder>
     */
    public function baseQuery(?int $clinicId = null): Builder
    {
        $query = LabOrder::query()->with(['patient', 'laboratory']);

        if ($clinicId !== null) {
            $query->withoutGlobalScope('clinic')->where('lab_orders.clinic_id', $clinicId);
        }

        return $query;
    }

    private function authorizeManage(User $actor): void
    {
        if (! $actor->can('lab_orders.manage')) {
            throw new DomainRuleException('No tienes permiso para gestionar órdenes de laboratorio.');
        }
    }

    private function patientInClinic(int $patientId, int $clinicId): Patient
    {
        $patient = Patient::query()->withoutGlobalScope('clinic')
            ->whereKey($patientId)
            ->where('clinic_id', $clinicId)
            ->first();

        if ($patient === null) {
            throw new DomainRuleException('Paciente no encontrado en esta clínica.');
        }

        return $patient;
    }

    private function laboratoryInClinic(int $contactId, int $clinicId): void
    {
        $exists = ExternalContact::query()->withoutGlobalScope('clinic')
            ->whereKey($contactId)
            ->where('clinic_id', $clinicId)
            ->where('is_active', true)
            ->exists();

        if (! $exists) {
            throw new DomainRuleException('Laboratorio no válido o inactivo.');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertPlanLink(Patient $patient, array $data): void
    {
        $planId = $data['treatment_plan_id'] ?? null;
        $itemId = $data['treatment_plan_item_id'] ?? null;

        if ($planId === null && $itemId === null) {
            return;
        }

        if ($planId !== null) {
            $ok = TreatmentPlan::query()->whereKey($planId)->where('patient_id', $patient->id)->exists();
            if (! $ok) {
                throw new DomainRuleException('El plan de tratamiento no pertenece al paciente.');
            }
        }

        if ($itemId !== null) {
            $item = TreatmentPlanItem::query()->whereKey($itemId)->first();
            if ($item === null) {
                throw new DomainRuleException('Ítem de plan no encontrado.');
            }
            $plan = TreatmentPlan::query()->whereKey($item->plan_id)->first();
            if ($plan === null || (int) $plan->patient_id !== (int) $patient->id) {
                throw new DomainRuleException('El ítem no pertenece al paciente.');
            }
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function applyStatusSideEffects(
        LabOrder $order,
        LabOrderStatus $old,
        LabOrderStatus $next,
        array &$payload,
    ): void {
        if ($next === $old) {
            return;
        }

        if ($next === LabOrderStatus::Sent && empty($payload['sent_date']) && $order->sent_date === null) {
            $payload['sent_date'] = ClinicClock::today()->toDateString();
        }

        if ($next !== LabOrderStatus::Draft && $order->sent_date === null && empty($payload['sent_date'])) {
            throw new DomainRuleException('Registra la fecha de envío antes de avanzar el estado.');
        }

        if ($next === LabOrderStatus::Received && $old !== LabOrderStatus::Received && ! array_key_exists('received_date', $payload)) {
            $payload['received_date'] = ClinicClock::today()->toDateString();
        }

        if ($next === LabOrderStatus::Installed && $old !== LabOrderStatus::Installed && ! array_key_exists('installed_date', $payload)) {
            $payload['installed_date'] = ClinicClock::today()->toDateString();
        }

        if ($next === LabOrderStatus::Cancelled && in_array($old, [LabOrderStatus::Received, LabOrderStatus::Installed], true)) {
            throw new DomainRuleException('No se puede cancelar una orden ya recibida o instalada.');
        }
    }

    private function nullIfEmpty(mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }

        if (is_string($value) && trim($value) === '') {
            return null;
        }

        return $value;
    }
}

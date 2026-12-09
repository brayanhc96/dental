<?php

namespace App\Services;

use App\Enums\LabImpressionType;
use App\Enums\LabOrderStatus;
use App\Enums\LabWorkType;
use App\Events\LabOrderStatusChanged;
use App\Models\Contact;
use App\Models\LabOrder;
use App\Models\Patient;
use App\Support\ClinicClock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Órdenes de laboratorio (réplica funcional de DentalPin `lab_orders`).
 *
 * - Al crear, la orden nace «enviada».
 * - El estado se cambia libremente (como la referencia); al pasar por primera vez a «recibida»
 *   se sella la fecha de recepción con el día de hoy en Lima, salvo que se indique otra.
 * - Paciente y fecha de envío no se editan; no hay borrado: se cancela.
 * - Cada cambio real de estado emite {@see LabOrderStatusChanged}.
 */
class LabOrderService
{
    /** Campos que se pueden editar después de crear (como `LabOrderUpdate` de la referencia). */
    private const EDITABLE = [
        'lab_contact_id', 'work_type', 'tooth_reference', 'impression_type', 'antagonist_info',
        'shade', 'status', 'expected_date', 'received_date', 'cost', 'notes',
    ];

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): LabOrder
    {
        $data = $this->normalize($data);

        $valid = Validator::make($data, [
            'patient_id' => ['required', 'integer'],
            'lab_contact_id' => ['required', 'integer'],
            'sent_date' => ['required', 'date_format:Y-m-d'],
            ...$this->fieldRules(),
        ], $this->messages())->validate();

        $this->assertPatient((int) $valid['patient_id']);
        $this->assertLab((int) $valid['lab_contact_id']);

        $order = new LabOrder;
        $order->patient_id = (int) $valid['patient_id'];
        $order->sent_date = $valid['sent_date'];
        $order->fill($this->only($valid, array_diff(self::EDITABLE, ['status', 'received_date'])));
        $order->status = LabOrderStatus::Sent;
        $order->created_by = auth()->id();
        $order->save();

        return $order;
    }

    /**
     * Edición parcial: solo cambian las claves presentes en $data.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(LabOrder $order, array $data): LabOrder
    {
        $data = $this->normalize(array_intersect_key($data, array_flip(self::EDITABLE)));

        $valid = Validator::make($data, [
            'lab_contact_id' => ['sometimes', 'required', 'integer'],
            'status' => ['sometimes', 'required', Rule::enum(LabOrderStatus::class)],
            'received_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            ...collect($this->fieldRules())->map(fn (array $rules) => ['sometimes', ...$rules])->all(),
        ], $this->messages())->validate();

        if (array_key_exists('lab_contact_id', $valid)) {
            $this->assertLab((int) $valid['lab_contact_id']);
        }

        return DB::transaction(function () use ($order, $valid): LabOrder {
            $previous = $order->status;
            $next = isset($valid['status']) ? LabOrderStatus::from($valid['status']) : $previous;

            // Se sella solo al ENTRAR en «recibida» y sin fecha indicada: repetir el estado no pisa la fecha original.
            if ($next === LabOrderStatus::Received && $previous !== LabOrderStatus::Received && ($valid['received_date'] ?? null) === null) {
                $valid['received_date'] = ClinicClock::today()->toDateString();
            }

            $order->fill($valid);
            $order->save();

            if ($previous !== $order->status) {
                LabOrderStatusChanged::dispatch(
                    (int) $order->clinic_id,
                    (int) $order->id,
                    (int) $order->patient_id,
                    $previous->value,
                    $order->status->value,
                    $order->work_type->value,
                    $order->tooth_reference,
                );
            }

            return $order;
        });
    }

    public function changeStatus(LabOrder $order, string $status): LabOrder
    {
        return $this->update($order, ['status' => $status]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function fieldRules(): array
    {
        return [
            'work_type' => ['required', Rule::enum(LabWorkType::class)],
            'tooth_reference' => ['nullable', 'string', 'max:50'],
            'impression_type' => ['nullable', Rule::enum(LabImpressionType::class)],
            'antagonist_info' => ['nullable', 'string', 'max:500'],
            'shade' => ['nullable', Rule::in(LabOrder::SHADES)],
            'expected_date' => ['nullable', 'date_format:Y-m-d'],
            'cost' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'patient_id.required' => 'Elige el paciente.',
            'lab_contact_id.required' => 'Elige el laboratorio.',
            'sent_date.required' => 'Indica la fecha de envío.',
            'sent_date.date_format' => 'La fecha de envío no es válida.',
            'expected_date.date_format' => 'La fecha prevista no es válida.',
            'received_date.date_format' => 'La fecha de recepción no es válida.',
            'work_type.required' => 'Elige el tipo de trabajo.',
            'work_type.enum' => 'Elige un tipo de trabajo válido.',
            'impression_type.enum' => 'Elige un tipo de impresión válido.',
            'shade.in' => 'Elige un color de la guía VITA.',
            'status.enum' => 'Elige un estado válido.',
            'tooth_reference.max' => 'Las piezas admiten hasta 50 caracteres.',
            'antagonist_info.max' => 'El antagonista admite hasta 500 caracteres.',
            'cost.numeric' => 'El costo debe ser un número.',
            'cost.decimal' => 'Usa como máximo 2 decimales en el costo.',
            'cost.min' => 'El costo no puede ser negativo.',
            'cost.max' => 'El costo es demasiado alto.',
            'notes.max' => 'Las notas admiten hasta 2000 caracteres.',
        ];
    }

    /** El paciente debe ser de esta clínica (el scope global de clínica hace el filtro). */
    private function assertPatient(int $patientId): void
    {
        if (! Patient::query()->whereKey($patientId)->exists()) {
            throw ValidationException::withMessages(['patient_id' => 'El paciente no pertenece a este consultorio.']);
        }
    }

    /** El laboratorio debe ser un contacto de esta clínica (como la referencia). */
    private function assertLab(int $contactId): void
    {
        if (! Contact::query()->whereKey($contactId)->exists()) {
            throw ValidationException::withMessages(['lab_contact_id' => 'El laboratorio no pertenece a este consultorio.']);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalize(array $data): array
    {
        return array_map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v, $data);
    }

    /**
     * @param  array<string, mixed>  $valid
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    private function only(array $valid, array $keys): array
    {
        return array_intersect_key($valid, array_flip($keys));
    }
}

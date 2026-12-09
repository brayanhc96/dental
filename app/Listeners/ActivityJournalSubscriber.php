<?php

namespace App\Listeners;

use App\Events\LabOrderStatusChanged;
use App\Events\PeriodontogramSnapshotClosed;
use App\Events\PrescriptionCancelled;
use App\Events\PrescriptionIssued;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Quote;
use App\Models\Recall;
use App\Services\ActivityJournalService;
use BackedEnum;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Model;

/**
 * Alimenta el diario de actividad (réplica DentalPin `activity_journal`) escuchando eventos de modelo
 * y de dominio que ya existen; no modifica los servicios que los publican. Se ejecuta dentro de la
 * transacción del que publica, así la fila se confirma o revierte con la operación.
 * Payload: ids, estados y datos administrativos no clínicos (número, versión, monto, motivo); nunca
 * toArray(), para no copiar campos clínicos cifrados ni notas libres.
 */
final class ActivityJournalSubscriber
{
    /** Estado de cita → evento DentalPin. 'requested' (reserva web sin confirmar) no se registra. */
    private const APPOINTMENT_EVENTS = [
        'scheduled' => 'appointment.scheduled',
        'confirmed' => 'appointment.confirmed',
        'waiting' => 'appointment.checked_in',
        'in_chair' => 'appointment.in_treatment',
        'completed' => 'appointment.completed',
        'cancelled' => 'appointment.cancelled',
        'no_show' => 'appointment.no_show',
    ];

    /** Estado de presupuesto → evento DentalPin. 'expired' y 'draft' no se registran (igual que la referencia). */
    private const QUOTE_EVENTS = [
        'sent' => 'budget.sent',
        'accepted' => 'budget.accepted',
        'rejected' => 'budget.rejected',
        'cancelled' => 'budget.cancelled',
    ];

    public function __construct(private readonly ActivityJournalService $journal) {}

    public static function registerModelEvents(): void
    {
        Appointment::created(fn (Appointment $a) => self::journal()->appointment($a, null));
        Appointment::updated(function (Appointment $a): void {
            if ($a->wasChanged('status')) {
                self::journal()->appointment($a, self::raw($a->getOriginal('status')));
            }
        });

        Quote::updated(function (Quote $q): void {
            $status = self::raw($q->status);
            if ($q->wasChanged('status') && isset(self::QUOTE_EVENTS[$status])) {
                self::journal()->write(self::QUOTE_EVENTS[$status], $q, [
                    'quote_id' => $q->id,
                    'patient_id' => $q->patient_id,
                    'number' => $q->number,
                    'version' => $q->version,
                    'previous_status' => self::raw($q->getOriginal('status')),
                    'status' => $status,
                ]);
            }
        });

        PaymentAllocation::created(function (PaymentAllocation $allocation): void {
            $payment = Payment::query()->find($allocation->payment_id);
            self::journal()->write('payment.allocated', $allocation, [
                'payment_id' => $allocation->payment_id,
                'patient_id' => $payment?->patient_id,
                'quote_id' => $allocation->quote_id,
                'amount' => (string) $allocation->getAttribute('amount'),
            ]);
        });

        Payment::updated(function (Payment $p): void {
            if ($p->wasChanged('status') && self::raw($p->status) === 'voided') {
                self::journal()->write('payment.voided', $p, [
                    'payment_id' => $p->id,
                    'patient_id' => $p->patient_id,
                    'number' => $p->number,
                    'amount' => (string) $p->amount,
                    'voided_by' => $p->voided_by,
                ]);
            }
        });

        Patient::created(fn (Patient $p) => self::journal()->write('patient.created', $p, [
            'patient_id' => $p->id,
            'status' => self::raw($p->status),
        ]));
        Patient::updated(function (Patient $p): void {
            if ($p->wasChanged('status') && self::raw($p->status) === 'archived') {
                self::journal()->write('patient.archived', $p, ['patient_id' => $p->id]);
            }
        });

        Recall::created(fn (Recall $r) => self::journal()->write('recall.created', $r, [
            'recall_id' => $r->id,
            'patient_id' => $r->patient_id,
            'reason' => self::raw($r->reason),
            'due_month' => $r->due_month->toDateString(),
            'recommended_by' => $r->recommended_by,
        ]));
    }

    public function subscribe(Dispatcher $events): void
    {
        $events->listen(LabOrderStatusChanged::class, function (LabOrderStatusChanged $e): void {
            $this->journal->record('lab_order.status_changed', $e->clinicId, $this->withActor([
                'lab_order_id' => $e->orderId,
                'patient_id' => $e->patientId,
                'previous_status' => $e->previousStatus,
                'status' => $e->status,
                'work_type' => $e->workType,
            ]));
        });

        $events->listen(PrescriptionIssued::class, fn (PrescriptionIssued $e) => $this->journal->record('prescription.issued', $e->clinicId, $this->withActor([
            'prescription_id' => $e->prescriptionId,
            'patient_id' => $e->patientId,
        ])));

        $events->listen(PrescriptionCancelled::class, fn (PrescriptionCancelled $e) => $this->journal->record('prescription.cancelled', $e->clinicId, $this->withActor([
            'prescription_id' => $e->prescriptionId,
            'patient_id' => $e->patientId,
        ])));

        $events->listen(PeriodontogramSnapshotClosed::class, fn (PeriodontogramSnapshotClosed $e) => $this->journal->record('periodontogram.snapshot_closed', $e->clinicId, [
            'closed_by' => $e->closedBy,
            'snapshot_id' => $e->snapshotId,
            'patient_id' => $e->patientId,
        ]));
    }

    private function appointment(Appointment $a, ?string $previous): void
    {
        $status = self::raw($a->status);
        if (! isset(self::APPOINTMENT_EVENTS[$status])) {
            return;
        }

        $this->write(self::APPOINTMENT_EVENTS[$status], $a, [
            'appointment_id' => $a->id,
            'patient_id' => $a->patient_id,
            'dentist_id' => $a->dentist_id,
            'previous_status' => $previous,
            'status' => $status,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function write(string $eventType, Model $model, array $payload): void
    {
        $clinicId = $model->getAttribute('clinic_id');
        if (! is_numeric($clinicId)) {
            return;
        }

        $this->journal->record($eventType, (int) $clinicId, $this->withActor($payload));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function withActor(array $payload): array
    {
        $actorId = auth()->guard('web')->id();

        return $actorId === null ? $payload : ['actor_id' => (int) $actorId, ...$payload];
    }

    private static function journal(): self
    {
        return app(self::class);
    }

    private static function raw(mixed $value): ?string
    {
        if ($value instanceof BackedEnum) {
            return (string) $value->value;
        }

        return $value === null ? null : (string) $value;
    }
}

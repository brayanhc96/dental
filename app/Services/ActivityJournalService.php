<?php

namespace App\Services;

use App\Models\ActivityJournalEntry;
use App\Support\ClinicClock;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Diario de actividad append-only (réplica DentalPin `activity_journal`).
 * record() lo llaman solo los oyentes de ActivityJournalSubscriber; no hay editar ni borrar.
 */
final class ActivityJournalService
{
    /** Claves del payload que identifican al autor, en orden de prioridad. */
    private const ACTOR_KEYS = ['actor_id', 'user_id', 'performed_by', 'created_by', 'issued_by', 'closed_by', 'recommended_by'];

    /**
     * Tipos de evento que este sistema publica hoy, con su etiqueta en español.
     *
     * @var array<string, string>
     */
    public const EVENT_LABELS = [
        'appointment.scheduled' => 'Cita agendada',
        'appointment.confirmed' => 'Cita confirmada',
        'appointment.checked_in' => 'Paciente en sala de espera',
        'appointment.in_treatment' => 'Paciente en el sillón',
        'appointment.completed' => 'Cita atendida',
        'appointment.cancelled' => 'Cita cancelada',
        'appointment.no_show' => 'Inasistencia',
        'budget.sent' => 'Presupuesto enviado',
        'budget.accepted' => 'Presupuesto aceptado',
        'budget.rejected' => 'Presupuesto rechazado',
        'budget.cancelled' => 'Presupuesto anulado',
        'payment.allocated' => 'Pago aplicado',
        'payment.voided' => 'Pago anulado',
        'patient.created' => 'Paciente registrado',
        'patient.archived' => 'Paciente archivado',
        'recall.created' => 'Seguimiento creado',
        'lab_order.status_changed' => 'Orden de laboratorio: cambio de estado',
        'prescription.issued' => 'Receta emitida',
        'prescription.cancelled' => 'Receta anulada',
        'periodontogram.snapshot_closed' => 'Periodontograma cerrado',
        'staff_attendance.clocked' => 'Marcación de asistencia',
    ];

    private static ?bool $ready = null;

    /**
     * Si la migración del diario aún no se corrió (BD real pendiente), no se escribe nada:
     * así citas, pacientes, pagos y presupuestos siguen funcionando. Se memoriza por proceso.
     */
    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('activity_journal_entries');
    }

    public static function label(string $eventType): string
    {
        return self::EVENT_LABELS[$eventType] ?? $eventType;
    }

    /**
     * Escribe una fila. El payload lleva ids, estados y datos administrativos (nunca datos clínicos ni notas libres).
     *
     * @param  array<string, mixed>  $payload
     */
    public function record(string $eventType, int $clinicId, array $payload): ?ActivityJournalEntry
    {
        if (! self::ready()) {
            return null;
        }

        $actorId = null;
        foreach (self::ACTOR_KEYS as $key) {
            if (is_numeric($payload[$key] ?? null)) {
                $actorId = (int) $payload[$key];
                break;
            }
        }

        $patientId = is_numeric($payload['patient_id'] ?? null) ? (int) $payload['patient_id'] : null;

        // Primer *_id del payload que no sea clínica, paciente ni autor: la entidad de origen.
        $sourceEntityId = null;
        foreach ($payload as $key => $value) {
            if (! str_ends_with((string) $key, '_id') || ! is_numeric($value)) {
                continue;
            }
            if (in_array($key, ['clinic_id', 'patient_id', ...self::ACTOR_KEYS], true)) {
                continue;
            }
            $sourceEntityId = (int) $value;
            break;
        }

        $entry = new ActivityJournalEntry([
            'event_type' => $eventType,
            'actor_id' => $actorId,
            'patient_id' => $patientId,
            'source_table' => strstr($eventType, '.', true) ?: $eventType,
            // Eventos solo de paciente (patient.created): la fila trata del propio paciente.
            'source_entity_id' => $sourceEntityId ?? $patientId,
            'payload' => $payload,
            'occurred_at' => isset($payload['occurred_at']) ? Carbon::parse((string) $payload['occurred_at']) : now(),
        ]);
        $entry->clinic_id = $clinicId;
        $entry->save();

        return $entry;
    }

    /**
     * @param  array{event_type?: string, actor_id?: int|string, patient_id?: int|string, date_from?: string, date_to?: string}  $filters
     * @return LengthAwarePaginator<int, ActivityJournalEntry>
     */
    public function list(array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        $perPage = max(1, min(100, $perPage));

        return ActivityJournalEntry::query()
            ->with(['actor:id,name', 'patient:id,first_names,paternal_surname,maternal_surname,clinical_record_number'])
            ->when(filled($filters['event_type'] ?? null), fn ($q) => $q->where('event_type', $filters['event_type']))
            ->when(filled($filters['actor_id'] ?? null), fn ($q) => $q->where('actor_id', (int) $filters['actor_id']))
            ->when(filled($filters['patient_id'] ?? null), fn ($q) => $q->where('patient_id', (int) $filters['patient_id']))
            ->when(filled($filters['date_from'] ?? null), fn ($q) => $q->where('occurred_at', '>=', ClinicClock::fromLocal((string) $filters['date_from'], '00:00')))
            ->when(filled($filters['date_to'] ?? null), fn ($q) => $q->where('occurred_at', '<', ClinicClock::fromLocal((string) $filters['date_to'], '00:00')->addDay()))
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }
}

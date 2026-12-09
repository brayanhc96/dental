<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Enums\NotificationType;
use App\Enums\RecallReason;
use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\Patient;
use App\Models\Recall;
use App\Models\Service;
use App\Models\User;
use App\Support\ClinicClock;
use App\Support\ClinicContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Envío por eventos (réplica DentalPin `notifications/handlers.py`, `tasks.py` y `recall_reminders`):
 * - cita agendada → confirmación; cita cancelada → aviso de cancelación;
 * - barrido programado → recordatorio N horas antes;
 * - recall creado → aviso de control;
 * - paciente registrado → bienvenida (manual por defecto, como la referencia).
 * Se engancha a los eventos de Eloquent para no tocar los servicios de agenda ni de recalls.
 * Nunca lanza: un aviso que falla no puede romper la cita ni el recall.
 */
final class NotificationTriggers
{
    /** Estados en que la cita sigue en pie (confirmación y recordatorio). */
    private const ACTIVE = [AppointmentStatus::Scheduled, AppointmentStatus::Confirmed];

    public function __construct(
        private readonly NotificationGateway $gateway,
        private readonly NotificationSettingsService $settings,
    ) {}

    public static function register(): void
    {
        Appointment::created(fn (Appointment $a) => self::afterCommit(fn (self $t) => $t->onAppointmentCreated($a)));
        Appointment::updated(function (Appointment $a): void {
            if (! $a->wasChanged('status')) {
                return;
            }
            $previous = $a->getOriginal('status');
            self::afterCommit(fn (self $t) => $t->onAppointmentStatusChanged($a, $previous));
        });
        Recall::created(fn (Recall $r) => self::afterCommit(fn (self $t) => $t->onRecallCreated($r)));
        // 2026-12-04: bienvenida al registrar un paciente (DentalPin `patient.created`).
        Patient::created(fn (Patient $p) => self::afterCommit(fn (self $t) => $t->onPatientCreated($p)));
    }

    /**
     * Bienvenida (DentalPin `on_patient_created`): sin correo no se registra nada.
     * Por defecto la clínica la tiene activa pero manual; mientras no active el envío automático
     * no se deja ninguna fila (decisión propia: evita una fila «omitido» por cada paciente registrado).
     */
    public function onPatientCreated(Patient $patient): void
    {
        if (trim((string) $patient->email) === '') {
            return;
        }

        $clinicId = (int) $patient->clinic_id;
        $config = $this->settings->clinicSettings($clinicId)[NotificationType::Welcome->value];
        if (! $config['enabled'] || ! $config['auto_send']) {
            return;
        }

        ClinicContext::run($clinicId, function () use ($patient, $clinicId): void {
            $this->gateway->enqueue(
                $clinicId,
                NotificationType::Welcome,
                $patient,
                [
                    'paciente' => $patient->short_name,
                    'clinica' => $this->clinicName($clinicId),
                    'cuando' => '',
                    'servicio' => '',
                    'doctor' => '',
                    'enlace' => '',
                ],
                'patient.created',
                'welcome:'.$patient->id,
                triggeredByUserId: auth()->id(),
                meta: ['patient_id' => $patient->id],
            );
        });
    }

    /**
     * Corre después del commit (si la cita o el recall se deshacen, no se avisa) y nunca lanza.
     *
     * @param  callable(self): void  $callback
     */
    private static function afterCommit(callable $callback): void
    {
        DB::afterCommit(function () use ($callback): void {
            try {
                $callback(app(self::class));
            } catch (Throwable $e) {
                report($e);
            }
        });
    }

    public function onAppointmentCreated(Appointment $appointment): void
    {
        if ($this->isActive($appointment) && ! $this->isPast($appointment)) {
            $this->appointmentNotice($appointment, NotificationType::AppointmentConfirmation, 'appointment.scheduled');
        }
    }

    public function onAppointmentStatusChanged(Appointment $appointment, mixed $previous): void
    {
        $previous = $previous instanceof AppointmentStatus ? $previous : AppointmentStatus::tryFrom((string) $previous);

        if ($appointment->status === AppointmentStatus::Cancelled && ! $this->isPast($appointment)) {
            $this->appointmentNotice($appointment, NotificationType::AppointmentCancelled, 'appointment.cancelled');

            return;
        }

        // Una solicitud del portal que la clínica acepta equivale a «cita agendada».
        if ($previous === AppointmentStatus::Requested && $this->isActive($appointment) && ! $this->isPast($appointment)) {
            $this->appointmentNotice($appointment, NotificationType::AppointmentConfirmation, 'appointment.scheduled');
        }
    }

    public function onRecallCreated(Recall $recall): void
    {
        $clinicId = (int) $recall->clinic_id;

        ClinicContext::run($clinicId, function () use ($recall, $clinicId): void {
            $patient = $this->patient($clinicId, (int) $recall->patient_id);
            if ($patient === null) {
                return;
            }

            $reason = $recall->reason;
            $dueMonth = CarbonImmutable::parse($recall->due_month)->locale('es');

            $this->gateway->enqueue(
                $clinicId,
                NotificationType::RecallReminder,
                $patient,
                [
                    'paciente' => $patient->short_name,
                    'clinica' => $this->clinicName($clinicId),
                    'cuando' => $dueMonth->translatedFormat('F \d\e Y'),
                    'servicio' => $reason === RecallReason::Checkup ? 'control' : 'control ('.mb_strtolower($reason->label()).')',
                    'doctor' => '',
                    'enlace' => '',
                ],
                'recall.created',
                'recall_reminder:'.$recall->id,
                meta: ['recall_id' => $recall->id],
            );
        });
    }

    /**
     * Barrido programado: recordatorio a las citas que empiezan dentro de las próximas N horas.
     * Idempotente por clave (corre cada 5 minutos sin duplicar). Devuelve cuántos avisos registró.
     */
    public function sweepAppointmentReminders(): int
    {
        $count = 0;
        $now = now()->utc();

        foreach (Clinic::query()->pluck('id') as $clinicId) {
            $clinicId = (int) $clinicId;
            $config = $this->settings->clinicSettings($clinicId)[NotificationType::AppointmentReminder->value];
            if (! $config['enabled'] || ! $config['auto_send']) {
                continue;
            }

            $appointments = Appointment::query()
                ->withoutGlobalScope('clinic')
                ->where('clinic_id', $clinicId)
                ->whereIn('status', array_map(fn (AppointmentStatus $s) => $s->value, self::ACTIVE))
                ->where('starts_at', '>', $now)
                ->where('starts_at', '<=', $now->copy()->addHours((int) $config['hours_before']))
                ->orderBy('starts_at')
                ->get();

            foreach ($appointments as $appointment) {
                try {
                    if ($this->appointmentNotice($appointment, NotificationType::AppointmentReminder, 'scheduler.appointment_reminder') !== null) {
                        $count++;
                    }
                } catch (Throwable $e) {
                    report($e);
                }
            }
        }

        return $count;
    }

    private function appointmentNotice(Appointment $appointment, NotificationType $type, string $event): mixed
    {
        $clinicId = (int) $appointment->clinic_id;

        return ClinicContext::run($clinicId, function () use ($appointment, $type, $event, $clinicId) {
            $patient = $this->patient($clinicId, (int) $appointment->patient_id);
            if ($patient === null) {
                return null;
            }

            $dentist = User::query()->withoutGlobalScopes()->find($appointment->dentist_id);
            $service = $appointment->service_id
                ? Service::query()->withoutGlobalScopes()->where('clinic_id', $clinicId)->find($appointment->service_id)
                : null;
            $local = ClinicClock::toLocal($appointment->starts_at);

            return $this->gateway->enqueue(
                $clinicId,
                $type,
                $patient,
                [
                    'paciente' => $patient->short_name,
                    'clinica' => $this->clinicName($clinicId),
                    'cuando' => $local->format('d/m/Y').' a las '.$local->format('H:i'),
                    'servicio' => $service->name ?? ($appointment->reason ?: 'su atención'),
                    'doctor' => $dentist->name ?? 'su odontólogo',
                    'enlace' => '',
                ],
                $event,
                $type->value.':'.$appointment->id,
                triggeredByUserId: auth()->id(),
                meta: ['appointment_id' => $appointment->id],
            );
        });
    }

    private function isActive(Appointment $appointment): bool
    {
        return in_array($appointment->status, self::ACTIVE, true);
    }

    private function isPast(Appointment $appointment): bool
    {
        return CarbonImmutable::parse($appointment->starts_at)->utc()->lessThanOrEqualTo(now()->utc());
    }

    private function patient(int $clinicId, int $patientId): ?Patient
    {
        return Patient::query()->withoutGlobalScope('clinic')->where('clinic_id', $clinicId)->find($patientId);
    }

    private function clinicName(int $clinicId): string
    {
        return (string) (Clinic::query()->whereKey($clinicId)->value('trade_name') ?? 'su clínica');
    }
}

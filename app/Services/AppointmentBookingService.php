<?php

namespace App\Services;

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\PatientStatus;
use App\Jobs\SyncRecallFromAppointment;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\Room;
use App\Models\User;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AppointmentBookingService
{
    public function __construct(
        private readonly AvailabilityService $availability,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{patient_id: int, dentist_id: int, room_id?: int|null, service_id?: int|null, starts_at: CarbonImmutable|string, ends_at: CarbonImmutable|string, reason?: string|null, notes?: string|null, source?: AppointmentSource, status?: AppointmentStatus}  $data
     */
    public function create(array $data): Appointment
    {
        return DB::transaction(function () use ($data): Appointment {
            $this->assertOwnAgenda((int) $data['dentist_id']);

            $dentist = User::query()->whereKey($data['dentist_id'])->lockForUpdate()->firstOrFail();
            $roomId = $data['room_id'] ?? null;
            $room = $roomId === null
                ? null
                : Room::query()->whereKey($roomId)->lockForUpdate()->first();
            $patient = Patient::query()->whereKey($data['patient_id'])->lockForUpdate()->firstOrFail();

            if ($room !== null && ! $room->is_active) {
                throw ValidationException::withMessages(['room_id' => 'Ese sillón no está disponible.']);
            }

            if (! in_array($patient->status, [PatientStatus::Active, PatientStatus::Prospect], true)) {
                throw ValidationException::withMessages(['patient_id' => 'Elige un paciente.']);
            }

            $start = CarbonImmutable::parse($data['starts_at'])->utc();
            $end = CarbonImmutable::parse($data['ends_at'])->utc();

            $this->assertNoOverlap($dentist, $room, $patient, $start, $end, null);

            $hours = $this->availability->isWithinWorkingHours($dentist, $start, $end);
            if ($hours !== null) {
                throw ValidationException::withMessages(['start_time' => $hours]);
            }

            $actor = auth()->user();
            $appointment = Appointment::query()->create([
                'clinic_id' => $dentist->clinic_id,
                'public_code' => $this->publicCode(),
                'patient_id' => $patient->id,
                'dentist_id' => $dentist->id,
                'room_id' => $room?->id,
                'service_id' => $data['service_id'] ?? null,
                'starts_at' => $start,
                'ends_at' => $end,
                'status' => $data['status'] ?? AppointmentStatus::Scheduled,
                'source' => $data['source'] ?? AppointmentSource::Staff,
                'reason' => $data['reason'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor instanceof User ? $actor->id : null,
                'updated_by' => $actor instanceof User ? $actor->id : null,
            ]);

            $this->audit->log('appointments.created', $appointment, [], [
                'starts_at' => $start->toDateTimeString(),
                'dentist_id' => $dentist->id,
            ]);

            if (in_array($appointment->status, [AppointmentStatus::Scheduled, AppointmentStatus::Confirmed, AppointmentStatus::Requested], true)) {
                DB::afterCommit(fn () => SyncRecallFromAppointment::dispatch(
                    (int) $appointment->clinic_id,
                    (int) $appointment->id,
                    'scheduled',
                ));
            }

            return $appointment;
        }, 3);
    }

    public function reschedule(Appointment $appointment, CarbonImmutable $startUtc, CarbonImmutable $endUtc, ?int $roomId = null): Appointment
    {
        return DB::transaction(function () use ($appointment, $startUtc, $endUtc, $roomId): Appointment {
            $dentist = User::query()->whereKey($appointment->dentist_id)->lockForUpdate()->firstOrFail();
            $room = $roomId !== null ? Room::query()->whereKey($roomId)->lockForUpdate()->first() : ($appointment->room_id !== null ? Room::query()->whereKey($appointment->room_id)->lockForUpdate()->first() : null);
            $patient = Patient::query()->whereKey($appointment->patient_id)->lockForUpdate()->firstOrFail();
            $start = $startUtc->utc();
            $end = $endUtc->utc();

            $this->assertNoOverlap($dentist, $room, $patient, $start, $end, $appointment->id);

            $hours = $this->availability->isWithinWorkingHours($dentist, $start, $end);
            if ($hours !== null) {
                throw ValidationException::withMessages(['start_time' => $hours]);
            }

            $before = ['starts_at' => (string) $appointment->starts_at, 'ends_at' => (string) $appointment->ends_at];
            $appointment->forceFill([
                'starts_at' => $start,
                'ends_at' => $end,
                'room_id' => $room?->id,
                'updated_by' => auth()->id(),
            ])->save();

            $this->audit->log('appointments.rescheduled', $appointment, $before, [
                'starts_at' => $start->toDateTimeString(),
                'ends_at' => $end->toDateTimeString(),
            ]);

            return $appointment->refresh();
        }, 3);
    }

    public function changeResources(Appointment $appointment, int $dentistId, ?int $roomId): Appointment
    {
        return DB::transaction(function () use ($appointment, $dentistId, $roomId): Appointment {
            $this->assertOwnAgenda($dentistId);
            $dentist = User::query()->whereKey($dentistId)->lockForUpdate()->firstOrFail();
            $room = $roomId !== null ? Room::query()->whereKey($roomId)->lockForUpdate()->first() : null;
            $patient = Patient::query()->whereKey($appointment->patient_id)->lockForUpdate()->firstOrFail();

            $this->assertNoOverlap($dentist, $room, $patient, $appointment->startsAtUtc(), $appointment->endsAtUtc(), $appointment->id);

            $hours = $this->availability->isWithinWorkingHours($dentist, $appointment->startsAtUtc(), $appointment->endsAtUtc());
            if ($hours !== null) {
                throw ValidationException::withMessages(['start_time' => $hours]);
            }

            $appointment->forceFill([
                'dentist_id' => $dentist->id,
                'room_id' => $room?->id,
                'updated_by' => auth()->id(),
            ])->save();

            $this->audit->log('appointments.resources_changed', $appointment, [], [
                'dentist_id' => $dentist->id,
                'room_id' => $room?->id,
            ]);

            return $appointment->refresh();
        }, 3);
    }

    public function transition(Appointment $appointment, AppointmentStatus $to, ?string $reason = null): Appointment
    {
        return DB::transaction(function () use ($appointment, $to, $reason): Appointment {
            $appointment = Appointment::query()->whereKey($appointment->id)->lockForUpdate()->firstOrFail();

            if (! $appointment->status->canTransitionTo($to)) {
                throw ValidationException::withMessages([
                    'status' => 'No se puede pasar una cita '.$appointment->status->label().' a '.$to->label().'.',
                ]);
            }

            if ($to === AppointmentStatus::Cancelled && (mb_strlen(trim((string) $reason)) < 3)) {
                throw ValidationException::withMessages([
                    'cancel_reason' => 'Indica el motivo de la cancelación.',
                ]);
            }

            if ($to === AppointmentStatus::NoShow && ClinicClock::now()->lessThanOrEqualTo(ClinicClock::toLocal($appointment->starts_at))) {
                throw ValidationException::withMessages([
                    'status' => 'Solo puedes marcar inasistencia después de la hora de la cita.',
                ]);
            }

            $before = ['status' => $appointment->status->value];
            $fill = ['status' => $to, 'updated_by' => auth()->id()];

            if ($to === AppointmentStatus::Confirmed) {
                $fill['confirmed_at'] = now();
            }
            if ($to === AppointmentStatus::Waiting) {
                $fill['checked_in_at'] = now();
            }
            if ($to === AppointmentStatus::InChair) {
                $fill['started_at'] = now();
            }
            if ($to === AppointmentStatus::Completed) {
                $fill['completed_at'] = now();
                Patient::query()->whereKey($appointment->patient_id)->update([
                    'last_visit_on' => ClinicClock::localDate($appointment->starts_at),
                ]);
            }
            if ($to === AppointmentStatus::Cancelled) {
                $fill['cancelled_at'] = now();
                $fill['cancel_reason'] = trim((string) $reason);
                $fill['cancelled_by'] = auth()->id();
            }

            $appointment->forceFill($fill)->save();
            $this->audit->log('appointments.transitioned', $appointment, $before, ['status' => $to->value]);

            $action = match ($to) {
                AppointmentStatus::Completed => 'completed',
                AppointmentStatus::Cancelled => 'cancelled',
                AppointmentStatus::Scheduled, AppointmentStatus::Confirmed => 'scheduled',
                default => null,
            };
            if ($action !== null) {
                $clinicId = (int) $appointment->clinic_id;
                $appointmentId = (int) $appointment->id;
                DB::afterCommit(fn () => SyncRecallFromAppointment::dispatch($clinicId, $appointmentId, $action));
            }

            return $appointment->refresh();
        }, 3);
    }

    private function assertOwnAgenda(int $dentistId): void
    {
        $user = auth()->user();

        if (! $user instanceof User || $user->can('appointments.view_all')) {
            return;
        }

        if ((int) $user->id !== $dentistId) {
            throw ValidationException::withMessages([
                'dentist_id' => 'Solo puedes agendar citas en tu propia agenda.',
            ]);
        }
    }

    private function assertNoOverlap(User $dentist, ?Room $room, Patient $patient, CarbonImmutable $start, CarbonImmutable $end, ?int $ignoreId): void
    {
        $conflicts = Appointment::query()
            ->whereIn('status', array_map(fn (AppointmentStatus $status) => $status->value, AppointmentStatus::blocking()))
            ->where('starts_at', '<', $end)
            ->where('ends_at', '>', $start)
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
            ->where(function ($query) use ($dentist, $room, $patient): void {
                $query->where('dentist_id', $dentist->id)->orWhere('patient_id', $patient->id);
                if ($room !== null) {
                    $query->orWhere('room_id', $room->id);
                }
            })
            ->with('patient')
            ->get();

        $dentistHit = $conflicts->first(fn (Appointment $row) => (int) $row->dentist_id === (int) $dentist->id);
        if ($dentistHit !== null) {
            throw ValidationException::withMessages([
                'start_time' => $this->dentistConflictMessage($dentist, $dentistHit),
            ]);
        }

        if ($room !== null) {
            $roomHit = $conflicts->first(fn (Appointment $row) => (int) $row->room_id === (int) $room->id);
            if ($roomHit !== null) {
                $from = ClinicClock::toLocal($roomHit->starts_at)->format('H:i');
                $to = ClinicClock::toLocal($roomHit->ends_at)->format('H:i');
                throw ValidationException::withMessages([
                    'room_id' => "El {$room->name} está ocupado de {$from} a {$to}. Elige otro sillón u horario.",
                ]);
            }
        }

        $patientHit = $conflicts->first(fn (Appointment $row) => (int) $row->patient_id === (int) $patient->id);
        if ($patientHit !== null) {
            $from = ClinicClock::toLocal($patientHit->starts_at)->format('H:i');
            $to = ClinicClock::toLocal($patientHit->ends_at)->format('H:i');
            throw ValidationException::withMessages([
                'patient_id' => "{$patient->full_name} ya tiene una cita de {$from} a {$to} ese día.",
            ]);
        }
    }

    private function dentistConflictMessage(User $dentist, Appointment $conflict): string
    {
        $from = ClinicClock::toLocal($conflict->starts_at)->format('H:i');
        $to = ClinicClock::toLocal($conflict->ends_at)->format('H:i');
        $viewer = auth()->user();
        $visible = $viewer instanceof User
            && Appointment::query()->visibleTo($viewer)->whereKey($conflict->id)->exists();

        if (! $visible) {
            return 'El horario se cruza con otra cita del profesional. Elige otro horario.';
        }

        $name = $conflict->patient->full_name;

        return "El Dr(a). {$dentist->name} ya tiene una cita de {$from} a {$to} ({$name}). Elige otro horario.";
    }

    private function publicCode(): string
    {
        $alphabet = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

        do {
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= $alphabet[random_int(0, 31)];
            }
        } while (Appointment::withoutGlobalScope('clinic')->where('public_code', $code)->exists());

        return $code;
    }
}

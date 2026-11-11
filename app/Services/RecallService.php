<?php

namespace App\Services;

use App\Enums\RecallChannel;
use App\Enums\RecallOutcome;
use App\Enums\RecallPriority;
use App\Enums\RecallReason;
use App\Enums\RecallStatus;
use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\Patient;
use App\Models\Recall;
use App\Models\RecallContactAttempt;
use App\Support\ClinicClock;
use App\Support\ClinicContext;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

final class RecallService
{
    /**
     * @param  array{patient_id: int, due_month: string, reason?: string, due_date?: string|null, reason_note?: string|null, priority?: string, assigned_professional_id?: int|null}  $data
     */
    public function create(array $data, ?int $recommendedBy = null): Recall
    {
        $reason = RecallReason::from($data['reason'] ?? RecallReason::Checkup->value);
        $patient = Patient::query()->findOrFail($data['patient_id']);
        $dueMonth = $this->normalizeDueMonth(CarbonImmutable::parse($data['due_month']));

        $existing = Recall::query()
            ->where('patient_id', $patient->id)
            ->where('reason', $reason->value)
            ->whereIn('status', array_map(fn (RecallStatus $s) => $s->value, RecallStatus::active()))
            ->first();

        if ($existing !== null) {
            $existing->forceFill([
                'due_month' => $dueMonth->toDateString(),
                'due_date' => $data['due_date'] ?? $existing->due_date,
                'reason_note' => $data['reason_note'] ?? $existing->reason_note,
                'priority' => RecallPriority::from($data['priority'] ?? $existing->priority->value),
            ])->save();

            return $existing->refresh();
        }

        return Recall::query()->create([
            'patient_id' => $patient->id,
            'due_month' => $dueMonth->toDateString(),
            'due_date' => $data['due_date'] ?? null,
            'reason' => $reason,
            'reason_note' => $data['reason_note'] ?? null,
            'priority' => RecallPriority::from($data['priority'] ?? RecallPriority::Normal->value),
            'status' => RecallStatus::Pending,
            'recommended_by' => $recommendedBy,
            'assigned_professional_id' => $data['assigned_professional_id'] ?? null,
        ]);
    }

    public function snooze(Recall $recall, int $months, ?string $note = null, ?int $byUser = null): Recall
    {
        if ($months < 1 || $months > 24) {
            throw ValidationException::withMessages(['months' => 'Posponer entre 1 y 24 meses.']);
        }
        $this->assertOpen($recall);

        $due = CarbonImmutable::parse($recall->due_month->toDateString())->addMonthsNoOverflow($months)->startOfMonth();
        $stamp = ClinicClock::today()->toDateString().' ('.($byUser ?? 'sistema').'): pospuesto +'.$months.' mes(es)';
        if ($note) {
            $stamp .= ' · '.$note;
        }

        $recall->forceFill([
            'due_month' => $due->toDateString(),
            'reason_note' => trim((string) $recall->reason_note."\n".$stamp),
            'status' => RecallStatus::Pending,
        ])->save();

        return $recall->refresh();
    }

    public function cancel(Recall $recall, ?string $note = null): Recall
    {
        $recall->forceFill([
            'status' => RecallStatus::Cancelled,
            'reason_note' => $note
                ? trim((string) $recall->reason_note."\ncancelado: ".$note)
                : $recall->reason_note,
        ])->save();

        return $recall->refresh();
    }

    public function markDone(Recall $recall): Recall
    {
        $recall->forceFill([
            'status' => RecallStatus::Done,
            'completed_at' => now(),
        ])->save();

        return $recall->refresh();
    }

    /**
     * @param  array{channel: string, outcome: string, note?: string|null, linked_appointment_id?: int|null}  $data
     */
    public function logAttempt(Recall $recall, array $data, ?int $byUser = null): RecallContactAttempt
    {
        $outcome = RecallOutcome::from($data['outcome']);
        $channel = RecallChannel::from($data['channel']);
        $this->assertOpen($recall);

        $linkedAppointmentId = null;
        if ($outcome === RecallOutcome::Scheduled && isset($data['linked_appointment_id'])) {
            // Scope de clínica (BelongsToClinic) + mismo paciente: no se enlaza una cita ajena.
            $linkedAppointmentId = Appointment::query()
                ->whereKey($data['linked_appointment_id'])
                ->where('patient_id', $recall->patient_id)
                ->value('id');
            if ($linkedAppointmentId === null) {
                throw ValidationException::withMessages(['linked_appointment_id' => 'La cita no pertenece a este paciente.']);
            }
        }

        $attempt = RecallContactAttempt::query()->create([
            'recall_id' => $recall->id,
            'attempted_by' => $byUser,
            'channel' => $channel,
            'outcome' => $outcome,
            'note' => $data['note'] ?? null,
        ]);

        $status = $recall->status;
        if ($outcome === RecallOutcome::Scheduled) {
            $status = RecallStatus::ContactedScheduled;
        } elseif ($outcome === RecallOutcome::Declined) {
            $status = RecallStatus::ContactedDeclined;
        } elseif (in_array($outcome, [RecallOutcome::NoAnswer, RecallOutcome::Voicemail, RecallOutcome::WrongNumber], true)
            && $recall->status === RecallStatus::Pending) {
            $status = RecallStatus::ContactedNoAnswer;
        }

        $fill = [
            'contact_attempt_count' => $recall->contact_attempt_count + 1,
            'last_contact_attempt_at' => now(),
            'status' => $status,
        ];
        if ($linkedAppointmentId !== null) {
            $fill['linked_appointment_id'] = (int) $linkedAppointmentId;
        }
        $recall->forceFill($fill)->save();

        return $attempt;
    }

    public function linkAppointment(Recall $recall, Appointment $appointment): Recall
    {
        $fill = ['linked_appointment_id' => $appointment->id];
        if (in_array($recall->status, RecallStatus::autoLinkable(), true)) {
            $fill['status'] = RecallStatus::ContactedScheduled;
        }
        $recall->forceFill($fill)->save();

        return $recall->refresh();
    }

    public function autoLinkForAppointment(Appointment $appointment): ?Recall
    {
        $clinic = Clinic::query()->find($appointment->clinic_id);
        if ($clinic !== null && ! $clinic->recall_auto_link) {
            return null;
        }

        $month = $this->normalizeDueMonth(CarbonImmutable::parse(
            ClinicClock::localDate($appointment->starts_at)
        ));

        $candidates = Recall::query()
            ->where('patient_id', $appointment->patient_id)
            ->whereIn('status', array_map(fn (RecallStatus $s) => $s->value, RecallStatus::autoLinkable()))
            ->where('due_month', '<=', $month->toDateString())
            ->whereNull('linked_appointment_id')
            ->limit(2)
            ->get();

        if ($candidates->count() !== 1) {
            return null;
        }

        return $this->linkAppointment($candidates->first(), $appointment);
    }

    public function completeLinked(Appointment $appointment): void
    {
        Recall::query()
            ->where('linked_appointment_id', $appointment->id)
            ->whereIn('status', array_map(fn (RecallStatus $s) => $s->value, RecallStatus::active()))
            ->get()
            ->each(fn (Recall $recall) => $this->markDone($recall));
    }

    public function unlinkCancelled(Appointment $appointment): void
    {
        Recall::query()
            ->where('linked_appointment_id', $appointment->id)
            ->get()
            ->each(function (Recall $recall): void {
                $recall->forceFill([
                    'linked_appointment_id' => null,
                    'status' => $recall->status === RecallStatus::ContactedScheduled
                        ? RecallStatus::Pending
                        : $recall->status,
                ])->save();
            });
    }

    public function markNeedsReviewForPatient(Patient $patient): void
    {
        Recall::query()
            ->where('patient_id', $patient->id)
            ->whereIn('status', array_map(fn (RecallStatus $s) => $s->value, RecallStatus::active()))
            ->update(['status' => RecallStatus::NeedsReview->value]);
    }

    public function openDueForClinic(int $clinicId): int
    {
        // run() restaura el contexto previo: no se filtra la clínica a lo que venga después.
        return ClinicContext::run($clinicId, function () use ($clinicId): int {
            $sequence = app(RecallSequence::class);
            $today = ClinicClock::today();
            $clinic = Clinic::query()->find($clinicId);
            $months = (int) ($clinic !== null ? ($clinic->default_recall_months ?? 6) : 6);
            $active = array_map(fn (RecallStatus $s) => $s->value, RecallStatus::active());

            $due = $sequence->candidates($months, $today)
                ->where('status', 'due')
                ->reject(fn (array $row) => (bool) $row['patient']->do_not_contact);

            // Recalls de control existentes, en una sola consulta (sin N+1).
            $existing = Recall::query()
                ->whereIn('patient_id', $due->map(fn (array $row) => $row['patient']->id)->all())
                ->where('reason', RecallReason::Checkup->value)
                ->get(['patient_id', 'status', 'created_at'])
                ->groupBy('patient_id');

            $created = 0;
            foreach ($due as $row) {
                /** @var Patient $patient */
                $patient = $row['patient'];
                $since = CarbonImmutable::parse((string) $patient->last_visit_on, ClinicClock::timezone())->utc();

                // Si ya hay uno activo (p. ej. pospuesto) o uno cerrado de este ciclo (cancelado, rechazado),
                // no se toca: si no, el job diario deshace el snooze o reabre lo cancelado.
                $handled = $existing->get($patient->id, collect())->contains(
                    fn (Recall $r) => in_array($r->status->value, $active, true) || $r->created_at?->gte($since)
                );
                if ($handled) {
                    continue;
                }

                $recall = $this->create([
                    'patient_id' => $patient->id,
                    'due_month' => $row['due_on']->startOfMonth()->toDateString(),
                    'due_date' => $row['due_on']->toDateString(),
                    'reason' => RecallReason::Checkup->value,
                ]);
                if ($recall->wasRecentlyCreated) {
                    $created++;
                }
            }

            return $created;
        });
    }

    /**
     * @return array{due_this_week: int, due_this_month: int, overdue: int, scheduled_this_month: int, completed_this_month: int, conversion_rate: float}
     */
    public function dashboardStats(): array
    {
        $today = ClinicClock::today();
        $monthStart = $today->startOfMonth()->toDateString();
        $weekEnd = $today->addDays(7)->toDateString();
        $monthEnd = $today->endOfMonth()->toDateString();

        $active = array_map(fn (RecallStatus $s) => $s->value, RecallStatus::active());

        $dueThisMonth = Recall::query()
            ->whereIn('status', $active)
            ->where('due_month', $monthStart)
            ->count();

        $dueThisWeek = Recall::query()
            ->whereIn('status', $active)
            ->whereBetween('due_date', [$today->toDateString(), $weekEnd])
            ->count();

        $overdue = Recall::query()
            ->whereIn('status', $active)
            ->where('due_month', '<', $monthStart)
            ->count();

        $scheduled = Recall::query()
            ->where('status', RecallStatus::ContactedScheduled)
            ->whereBetween('updated_at', [$today->startOfMonth()->utc(), $today->endOfMonth()->utc()])
            ->count();

        $completed = Recall::query()
            ->where('status', RecallStatus::Done)
            ->whereBetween('completed_at', [$today->startOfMonth()->utc(), $today->endOfMonth()->utc()])
            ->count();

        $touched = max(1, $scheduled + $completed);

        return [
            'due_this_week' => $dueThisWeek,
            'due_this_month' => $dueThisMonth,
            'overdue' => $overdue,
            'scheduled_this_month' => $scheduled,
            'completed_this_month' => $completed,
            'conversion_rate' => round($completed / $touched, 2),
        ];
    }

    /** Hecho y cancelado son finales: no admiten intentos ni posponer. */
    private function assertOpen(Recall $recall): void
    {
        if (in_array($recall->status, [RecallStatus::Done, RecallStatus::Cancelled], true)) {
            throw ValidationException::withMessages(['recall' => 'Este recall ya está cerrado.']);
        }
    }

    private function normalizeDueMonth(CarbonImmutable $date): CarbonImmutable
    {
        return $date->startOfMonth();
    }
}

<?php

namespace Database\Seeders\Demo;

use App\Actions\Patients\CreatePatient;
use App\Enums\AppointmentStatus;
use App\Enums\ClinicalNoteKind;
use App\Enums\Dentition;
use App\Enums\DiagnosisType;
use App\Enums\FindingCondition;
use App\Enums\IdentityDocumentType;
use App\Enums\PaymentMethod;
use App\Enums\RecallChannel;
use App\Enums\RecallOutcome;
use App\Enums\RecallPriority;
use App\Enums\RecallReason;
use App\Enums\RecallStatus;
use App\Enums\Sex;
use App\Enums\TreatmentItemStatus;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\Quote;
use App\Models\Service;
use App\Models\TreatmentPlan;
use App\Models\TreatmentPlanItem;
use App\Models\User;
use App\Services\AppointmentBookingService;
use App\Services\ClinicalNoteService;
use App\Services\OdontogramService;
use App\Services\PaymentService;
use App\Services\PlanQuoteService;
use App\Services\RecallService;
use App\Services\TreatmentPlanService;
use App\Support\ClinicClock;
use App\Support\Money;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Siembra un paciente demo (catálogo) con odontograma, citas, plan, presupuesto, notas, pagos y recalls.
 */
final class DemoPatientProvisioner
{
    private static int $globalAppointmentSlot = 0;

    public static function resetAppointmentSlots(): void
    {
        self::$globalAppointmentSlot = 0;
    }

    /** @var array<int, Appointment> */
    private array $visitAppointments = [];

    public function __construct(
        private readonly User $admin,
        /** @var array<string, User> */
        private readonly array $dentists,
        private readonly User $reception,
        private readonly CreatePatient $createPatient,
        private readonly OdontogramService $odontograms,
        private readonly ClinicalNoteService $clinicalNotes,
        private readonly AppointmentBookingService $appointments,
        private readonly TreatmentPlanService $plans,
        private readonly PlanQuoteService $quotes,
        private readonly PaymentService $payments,
        private readonly RecallService $recalls,
    ) {}

    /**
     * @param  array<string, mixed>  $row
     */
    public function seed(array $row): void
    {
        if ($this->patientExists($row['dni'])) {
            return;
        }

        $dentist = $this->dentists[$row['dentist']] ?? $this->admin;

        DB::transaction(function () use ($row, $dentist): void {
            auth()->login($this->admin);
            $this->visitAppointments = [];

            $patient = $this->createPatient($row, $dentist);
            $this->seedOdontogram($patient, $row);
            $this->seedVisits($patient, $row, $dentist, (string) $row['dni']);
            $this->seedClinicalNotes($patient, $row);
            $quote = $this->seedPlanAndQuote($patient, $row);
            if ($quote !== null) {
                $this->seedPayments($patient, $quote, $row);
            }
            $this->seedRecalls($patient, $row, $dentist);
        });
    }

    private function patientExists(string $dni): bool
    {
        return Patient::query()
            ->withoutGlobalScope('clinic')
            ->where('clinic_id', 1)
            ->where('document_number', $dni)
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function createPatient(array $row, User $dentist): Patient
    {
        $suffix = substr((string) $row['dni'], -3);
        $phone = '+51900000'.$suffix;

        $attributes = [
            'clinic_id' => 1,
            'document_type' => IdentityDocumentType::Dni,
            'document_number' => $row['dni'],
            'first_names' => $row['first_names'],
            'paternal_surname' => $row['paternal_surname'],
            'maternal_surname' => $row['maternal_surname'],
            'sex' => $row['sex'] === 'male' ? Sex::Male : Sex::Female,
            'birth_date' => $row['birth_date'],
            'email' => $row['email'],
            'phone_e164' => $phone,
            'district' => $row['district'] ?? null,
            'occupation' => $row['occupation'] ?? null,
            'referral_source' => $row['referral_source'] ?? null,
            'primary_dentist_id' => $dentist->id,
            'whatsapp_opt_in' => false,
            'do_not_contact' => false,
            'portal_enabled' => false,
            'data_consent_at' => now(),
        ];

        if (isset($row['guardian']) && is_array($row['guardian'])) {
            $g = $row['guardian'];
            $attributes['guardian_name'] = $g['name'] ?? null;
            $attributes['guardian_document_type'] = isset($g['dni']) ? IdentityDocumentType::Dni->value : null;
            $attributes['guardian_document_number'] = $g['dni'] ?? null;
            $attributes['guardian_phone_e164'] = isset($g['phone']) ? '+51'.$g['phone'] : null;
            $attributes['guardian_relationship'] = $g['relationship'] ?? null;
            $attributes['guardian_email'] = $row['email'];
        }

        $history = $row['history'] ?? [];

        return $this->createPatient->execute($attributes, $history, $this->admin);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function seedOdontogram(Patient $patient, array $row): void
    {
        $dentition = Dentition::from($row['dentition']);
        $chart = $this->odontograms->openInitial($patient, $dentition);

        foreach ($row['findings'] as $finding) {
            $payload = [
                'finding_code' => $finding['finding_code'],
                'tooth' => $finding['tooth'] ?? null,
                'tooth_to' => $finding['tooth_to'] ?? null,
                'arch' => $finding['arch'] ?? null,
                'surfaces' => $finding['surfaces'] ?? null,
                'abbreviation' => $finding['abbreviation'] ?? null,
            ];

            if (isset($finding['condition'])) {
                $payload['condition'] = FindingCondition::from($finding['condition']);
            }

            $this->odontograms->recordFinding($chart, $payload);
        }

        $notes = $row['chart_notes'] ?? [];
        if ($notes !== []) {
            $this->odontograms->saveNotes(
                $chart->refresh(),
                $notes[0] ?? null,
                $notes[1] ?? null,
            );
        }
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function seedVisits(Patient $patient, array $row, User $dentist, string $dni): void
    {
        $booking = $this->appointments;

        foreach ($row['visits'] as $index => $visit) {
            [$dayOffset, $result, $reason] = $visit;
            [$start, $end] = $this->appointmentWindow($dayOffset, $dni, $index);

            $targetStatus = match ($result) {
                'completed' => AppointmentStatus::Completed,
                'no_show' => AppointmentStatus::NoShow,
                'cancelled' => AppointmentStatus::Cancelled,
                'confirmed' => AppointmentStatus::Confirmed,
                default => AppointmentStatus::Scheduled,
            };

            $appointment = $booking->create([
                'patient_id' => $patient->id,
                'dentist_id' => $dentist->id,
                'room_id' => null,
                'starts_at' => $start,
                'ends_at' => $end,
                'reason' => $reason,
                'status' => AppointmentStatus::Scheduled,
            ]);

            if ($targetStatus === AppointmentStatus::Confirmed) {
                $appointment = $booking->transition($appointment, AppointmentStatus::Confirmed);
            }

            if ($targetStatus === AppointmentStatus::Completed) {
                $appointment = $booking->transition($appointment, AppointmentStatus::Confirmed);
                $appointment = $booking->transition($appointment, AppointmentStatus::Waiting);
                $appointment = $booking->transition($appointment, AppointmentStatus::InChair);
                $appointment = $booking->transition($appointment, AppointmentStatus::Completed);
            }

            if ($targetStatus === AppointmentStatus::NoShow) {
                $appointment = $booking->transition($appointment, AppointmentStatus::NoShow);
            }

            if ($targetStatus === AppointmentStatus::Cancelled) {
                $appointment = $booking->transition($appointment, AppointmentStatus::Cancelled, 'Cancelada por el paciente (demo).');
            }

            $this->visitAppointments[$index] = $appointment;
        }
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function appointmentWindow(int $dayOffset, string $dni, int $visitIndex): array
    {
        $slot = self::$globalAppointmentSlot++;
        $date = ClinicClock::today()->addDays($dayOffset + intdiv($slot, 8));
        while ($date->dayOfWeekIso > 5) {
            $date = $date->addDay();
        }

        $turn = $slot % 6;
        if ($turn < 3) {
            $hour = 9 + $turn;
            $minute = 0;
        } else {
            $hour = 15 + ($turn - 3);
            $minute = 15;
        }
        $start = ClinicClock::fromLocal($date->toDateString(), sprintf('%02d:%02d', $hour, $minute));
        $end = $start->addMinutes(45);

        return [$start, $end];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function seedClinicalNotes(Patient $patient, array $row): void
    {
        foreach ($row['notes'] ?? [] as $note) {
            $appointment = $this->visitAppointments[$note['visit']] ?? null;
            $kind = ClinicalNoteKind::from($note['kind']);

            $clinicalNote = $this->clinicalNotes->write(
                $patient,
                $kind,
                $note['body'],
                $appointment?->id,
                $note['teeth'] ?? null,
            );

            foreach ($note['dx'] ?? [] as $dx) {
                [$code, $type, $teeth] = $dx;
                $this->clinicalNotes->diagnose(
                    $clinicalNote,
                    $code,
                    DiagnosisType::from($type),
                    $teeth,
                );
            }

            $this->clinicalNotes->sign($clinicalNote->refresh());
        }
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function seedPlanAndQuote(Patient $patient, array $row): ?Quote
    {
        $planSpec = $row['plan'] ?? null;
        if ($planSpec === null) {
            return null;
        }

        $plan = $this->plans->create($patient, $planSpec['title'], $this->admin);
        $items = [];

        foreach ($planSpec['items'] as $line) {
            [$code, $qty, $discount, $tooth] = $line;
            $service = Service::query()->where('code', $code)->firstOrFail();
            $items[] = $this->plans->addItem(
                $plan,
                $service,
                (string) $qty,
                number_format((float) $discount, 2, '.', ''),
                $tooth,
                $this->admin,
            );
        }

        $flow = $planSpec['flow'] ?? 'draft';
        if ($flow === 'draft') {
            return null;
        }

        $quote = $this->plans->confirm($plan->refresh(), $this->admin);

        if ($flow === 'rejected_v2') {
            $sent = $this->quotes->send($quote, $this->reception);
            $this->quotes->reject($sent, $planSpec['reject_reason'] ?? 'Ajuste solicitado (demo).', $this->admin);

            foreach ($planSpec['remove_on_v2'] ?? [] as $index) {
                if (isset($items[$index])) {
                    $this->plans->removeItem($items[$index], $this->admin);
                }
            }

            $quote = $this->plans->confirm($plan->refresh(), $this->admin);
            $sent = $this->quotes->send($quote, $this->reception);
            $quote = $this->quotes->accept($sent, $this->admin);
            $this->markPlanItemsDone($plan->refresh(), $planSpec['done'] ?? [], $items);

            return $quote;
        }

        if (in_array($flow, ['sent', 'confirmed'], true)) {
            return $this->quotes->send($quote, $this->reception);
        }

        if ($flow === 'accepted') {
            $sent = $this->quotes->send($quote, $this->reception);
            $accepted = $this->quotes->accept($sent, $this->admin);
            $this->markPlanItemsDone($plan->refresh(), $planSpec['done'] ?? [], $items);

            return $accepted;
        }

        return $quote;
    }

    /**
     * @param  list<int>  $indices
     * @param  list<TreatmentPlanItem>  $items
     */
    private function markPlanItemsDone(TreatmentPlan $plan, array $indices, array $items): void
    {
        foreach ($indices as $index) {
            if (! isset($items[$index])) {
                continue;
            }

            $item = TreatmentPlanItem::query()->whereKey($items[$index]->id)->first();
            if ($item !== null) {
                $this->plans->setItemStatus($item, TreatmentItemStatus::Done, $this->admin);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function seedPayments(Patient $patient, Quote $quote, array $row): void
    {
        if ($quote->status->value !== 'accepted') {
            return;
        }

        $payments = $row['plan']['payments'] ?? [];
        if ($payments === []) {
            return;
        }

        auth()->login($this->reception);
        $remaining = Money::of($quote->total)->minus(Money::of($quote->paid_total));

        foreach ($payments as $payment) {
            $fraction = $payment['fraction'];
            $amount = match ($fraction) {
                'full' => $remaining,
                'half' => $remaining->dividedBy('2', RoundingMode::HALF_UP),
                'third' => $remaining->dividedBy('3', RoundingMode::HALF_UP),
                default => $remaining,
            };

            if ($amount->isZero() || $amount->isNegative()) {
                continue;
            }

            $method = PaymentMethod::from($payment['method']);

            $this->payments->register([
                'patient_id' => $patient->id,
                'amount' => (string) $amount,
                'method' => $method,
                'reference' => 'DEMO-'.$row['dni'].'-'.$fraction,
                'paid_date' => ClinicClock::today()->toDateString(),
            ], [['quote_id' => $quote->id, 'amount' => (string) $amount]]);

            $quote->refresh();
            $remaining = Money::of($quote->total)->minus(Money::of($quote->paid_total));
        }
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function seedRecalls(Patient $patient, array $row, User $dentist): void
    {
        foreach ($row['recalls'] ?? [] as $recallRow) {
            $months = (int) ($recallRow['months'] ?? 0);
            $dueMonth = ClinicClock::today()->addMonths($months)->startOfMonth();

            $recall = $this->recalls->create([
                'patient_id' => $patient->id,
                'due_month' => $dueMonth->toDateString(),
                'reason' => RecallReason::from($recallRow['reason'])->value,
                'reason_note' => $recallRow['note'] ?? null,
                'priority' => RecallPriority::from($recallRow['priority'] ?? 'normal')->value,
                'assigned_professional_id' => $dentist->id,
            ], $dentist->id);

            $status = $recallRow['status'] ?? 'pending';

            match ($status) {
                'done' => $this->recalls->markDone($recall),
                'cancelled' => $this->recalls->cancel($recall, $recallRow['note'] ?? 'Demo cancelado.'),
                'no_answer' => $this->recalls->logAttempt($recall, [
                    'channel' => RecallChannel::Phone->value,
                    'outcome' => RecallOutcome::NoAnswer->value,
                    'note' => $recallRow['note'] ?? null,
                ], $this->reception->id),
                'declined' => $this->recalls->logAttempt($recall, [
                    'channel' => RecallChannel::Whatsapp->value,
                    'outcome' => RecallOutcome::Declined->value,
                    'note' => $recallRow['note'] ?? null,
                ], $this->reception->id),
                'contacted_scheduled' => $recall->forceFill(['status' => RecallStatus::ContactedScheduled])->save(),
                default => null,
            };
        }
    }
}

<?php

use App\Actions\Patients\ArchivePatient;
use App\Enums\AppointmentStatus;
use App\Enums\PaymentMethod;
use App\Enums\QuoteStatus;
use App\Enums\UserRole;
use App\Events\LabOrderStatusChanged;
use App\Events\PeriodontogramSnapshotClosed;
use App\Events\PrescriptionCancelled;
use App\Events\PrescriptionIssued;
use App\Models\ActivityJournalEntry;
use App\Models\Clinic;
use App\Models\Patient;
use App\Models\ProfessionalSchedule;
use App\Models\Quote;
use App\Models\User;
use App\Services\ActivityJournalService;
use App\Services\AppointmentBookingService;
use App\Services\PaymentService;
use App\Services\PlanQuoteService;
use App\Services\RecallService;
use App\Support\ClinicClock;
use Carbon\Carbon;
use Database\Seeders\ClinicScheduleSeeder;
use Database\Seeders\Permissions\ActivityJournalPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(ClinicScheduleSeeder::class);
    $this->seed(ActivityJournalPermissionsSeeder::class);
    Carbon::setTestNow(Carbon::parse('2026-10-12 08:00:00', 'America/Lima'));
    $this->admin = User::query()->where('email', 'admin@consultorio.test')->firstOrFail();
    $this->actingAs($this->admin);
});

afterEach(function () {
    Carbon::setTestNow();
});

function ajDentist(): User
{
    $dentist = User::factory()->create(['name' => 'Dra. Journal']);
    $dentist->assignRole(UserRole::Dentist->value);
    ProfessionalSchedule::query()->create([
        'clinic_id' => 1, 'user_id' => $dentist->id, 'weekday' => 1,
        'start_time' => '09:00:00', 'end_time' => '13:00:00',
    ]);

    return $dentist;
}

test('registrar un paciente y agendar/confirmar su cita deja filas con autor, paciente y origen', function () {
    $patient = Patient::factory()->create();
    $appointment = app(AppointmentBookingService::class)->create([
        'patient_id' => $patient->id,
        'dentist_id' => ajDentist()->id,
        'starts_at' => ClinicClock::fromLocal('2026-10-12', '10:00'),
        'ends_at' => ClinicClock::fromLocal('2026-10-12', '10:30'),
    ]);
    app(AppointmentBookingService::class)->transition($appointment, AppointmentStatus::Confirmed);

    $types = ActivityJournalEntry::query()->orderBy('id')->pluck('event_type')->all();
    expect($types)->toContain('patient.created', 'appointment.scheduled', 'appointment.confirmed');

    $confirmed = ActivityJournalEntry::query()->where('event_type', 'appointment.confirmed')->firstOrFail();
    expect($confirmed->actor_id)->toBe($this->admin->id)
        ->and($confirmed->patient_id)->toBe($patient->id)
        ->and($confirmed->source_table)->toBe('appointment')
        ->and($confirmed->source_entity_id)->toBe($appointment->id)
        ->and($confirmed->payload['previous_status'])->toBe('scheduled')
        ->and($confirmed->payload['status'])->toBe('confirmed');

    $created = ActivityJournalEntry::query()->where('event_type', 'patient.created')->firstOrFail();
    expect($created->source_entity_id)->toBe($patient->id);
});

test('archivar paciente, crear seguimiento y rechazar presupuesto se registran desde los servicios reales', function () {
    $patient = Patient::factory()->create();
    app(RecallService::class)->create(['patient_id' => $patient->id, 'due_month' => '2026-12-01', 'reason' => 'hygiene'], $this->admin->id);

    $quote = Quote::factory()->create(['patient_id' => $patient->id, 'status' => QuoteStatus::Sent, 'accepted_at' => null]);
    app(PlanQuoteService::class)->reject($quote, 'Prefiere pensarlo', $this->admin);

    app(ArchivePatient::class)->execute($patient, $this->admin);

    $types = ActivityJournalEntry::query()->pluck('event_type')->all();
    expect($types)->toContain('recall.created', 'patient.archived', 'budget.rejected');

    $recall = ActivityJournalEntry::query()->where('event_type', 'recall.created')->firstOrFail();
    expect($recall->payload['reason'])->toBe('hygiene')
        ->and($recall->actor_id)->toBe($this->admin->id);

    $rejected = ActivityJournalEntry::query()->where('event_type', 'budget.rejected')->firstOrFail();
    expect($rejected->payload)->toMatchArray(['quote_id' => $quote->id, 'previous_status' => 'sent', 'status' => 'rejected'])
        ->and($rejected->payload)->not->toHaveKey('decision_reason');
});

test('el payload nunca copia datos clínicos ni nombres: solo ids y estados', function () {
    Patient::factory()->create(['first_names' => 'Secreto', 'paternal_surname' => 'Clínico']);

    $entry = ActivityJournalEntry::query()->where('event_type', 'patient.created')->firstOrFail();
    expect(json_encode($entry->payload))->not->toContain('Secreto')->not->toContain('Clínico');
});

test('es append-only: una fila no se puede editar ni borrar', function () {
    $entry = app(ActivityJournalService::class)->record('recall.created', 1, ['recall_id' => 9]);

    expect(fn () => $entry->forceFill(['event_type' => 'x'])->save())->toThrow(LogicException::class)
        ->and(fn () => $entry->delete())->toThrow(LogicException::class)
        ->and(ActivityJournalEntry::query()->whereKey($entry->id)->value('event_type'))->toBe('recall.created');
});

test('filtra por tipo, autor, paciente y rango de fechas (hora Lima) y ordena del más reciente', function () {
    $svc = app(ActivityJournalService::class);
    $svc->record('recall.created', 1, ['actor_id' => $this->admin->id, 'patient_id' => 5, 'recall_id' => 1, 'occurred_at' => '2026-10-10 15:00:00']);
    $svc->record('prescription.issued', 1, ['patient_id' => 6, 'prescription_id' => 2, 'occurred_at' => '2026-10-11 15:00:00']);
    $svc->record('prescription.issued', 1, ['patient_id' => 5, 'prescription_id' => 3, 'occurred_at' => '2026-10-12 04:00:00']); // 11/10 23:00 Lima

    expect($svc->list()->total())->toBe(3)
        ->and($svc->list()->first()->payload['prescription_id'])->toBe(3)
        ->and($svc->list(['event_type' => 'prescription.issued'])->total())->toBe(2)
        ->and($svc->list(['actor_id' => $this->admin->id])->total())->toBe(1)
        ->and($svc->list(['patient_id' => 5])->total())->toBe(2)
        ->and($svc->list(['date_from' => '2026-10-11', 'date_to' => '2026-10-11'])->total())->toBe(2)
        ->and($svc->list([], 500)->perPage())->toBe(100);
});

test('cada clínica ve solo su diario', function () {
    $other = Clinic::query()->create(['trade_name' => 'Otra', 'portal_channels' => '[]']);
    app(ActivityJournalService::class)->record('recall.created', $other->id, ['recall_id' => 1]);
    app(ActivityJournalService::class)->record('recall.created', 1, ['recall_id' => 2]);

    expect(app(ActivityJournalService::class)->list()->total())->toBe(1);
});

test('la pantalla es solo para quien tiene activity_journal.read (por defecto solo admin)', function () {
    app(ActivityJournalService::class)->record('prescription.issued', 1, ['prescription_id' => 7]);

    $this->get(route('activity-journal.index'))->assertOk()->assertSee('Registro de actividad')->assertSee('Receta emitida');

    foreach ([UserRole::Dentist, UserRole::Receptionist, UserRole::Assistant] as $role) {
        $user = User::factory()->create()->assignRole($role->value);
        $this->actingAs($user)->get(route('activity-journal.index'))->assertForbidden();
    }
});

test('el filtro de tipo de evento de la pantalla reduce el total', function () {
    $svc = app(ActivityJournalService::class);
    $svc->record('prescription.issued', 1, ['prescription_id' => 1]);
    $svc->record('recall.created', 1, ['recall_id' => 2]);

    Volt::test('pages.activity-journal.index')
        ->assertSee('2 registros')
        ->set('eventType', 'recall.created')
        ->assertSee('1 registro')
        ->assertDontSee('Receta emitida</span>', false);
});

test('cobro imputado a presupuesto, anulación del cobro y cancelación de presupuesto se registran', function () {
    $patient = Patient::factory()->create();
    $quote = Quote::factory()->create(['patient_id' => $patient->id]); // aceptado, total 108
    $payment = app(PaymentService::class)->register([
        'patient_id' => $patient->id,
        'amount' => '50.00',
        'method' => PaymentMethod::Yape,
        'reference' => 'OP-123456',
        'paid_date' => ClinicClock::today()->toDateString(),
    ], [['quote_id' => $quote->id, 'amount' => '50.00']]);
    app(PaymentService::class)->void($payment, 'Error de digitación', $this->admin);

    $draft = Quote::factory()->create(['patient_id' => $patient->id, 'status' => QuoteStatus::Draft, 'accepted_at' => null]);
    app(PlanQuoteService::class)->cancel($draft, 'Ya no lo necesita', $this->admin);

    $allocated = ActivityJournalEntry::query()->where('event_type', 'payment.allocated')->firstOrFail();
    expect($allocated->payload)->toMatchArray(['payment_id' => $payment->id, 'patient_id' => $patient->id, 'quote_id' => $quote->id, 'amount' => '50.00'])
        ->and($allocated->actor_id)->toBe($this->admin->id);
    expect(ActivityJournalEntry::query()->where('event_type', 'payment.voided')->firstOrFail()->payload)->toMatchArray(['payment_id' => $payment->id, 'voided_by' => $this->admin->id])
        ->and(ActivityJournalEntry::query()->where('event_type', 'budget.cancelled')->firstOrFail()->payload)->toMatchArray(['quote_id' => $draft->id, 'previous_status' => 'draft']);
});

test('eventos de dominio existentes (laboratorio, recetas, periodontograma) llegan al diario', function () {
    LabOrderStatusChanged::dispatch(1, 11, 5, 'sent', 'received', 'crown', '11');
    PrescriptionIssued::dispatch(1, 21, 5);
    PrescriptionCancelled::dispatch(1, 21, 5);
    PeriodontogramSnapshotClosed::dispatch(1, 5, 31, $this->admin->id, '2026-10-12 10:00:00', ['bop_pct' => 10.0, 'pi_pct' => 5.0, 'cal_mean_mm' => 2.0, 'deep_pockets_count' => 0]);

    $rows = ActivityJournalEntry::query()->get()->keyBy('event_type');
    expect($rows['lab_order.status_changed']->source_entity_id)->toBe(11)
        ->and($rows['lab_order.status_changed']->payload['status'])->toBe('received')
        ->and($rows['prescription.issued']->source_entity_id)->toBe(21)
        ->and($rows['prescription.cancelled']->actor_id)->toBe($this->admin->id)
        ->and($rows['periodontogram.snapshot_closed']->actor_id)->toBe($this->admin->id)
        ->and($rows['periodontogram.snapshot_closed']->source_entity_id)->toBe(31)
        ->and($rows->pluck('patient_id')->unique()->values()->all())->toBe([5]);
});

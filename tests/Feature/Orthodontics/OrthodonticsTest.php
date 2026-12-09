<?php

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\OrthoApplianceType;
use App\Enums\OrthoCaseStatus;
use App\Enums\OrthoHygiene;
use App\Enums\RecallReason;
use App\Enums\TreatmentPlanStatus;
use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\Clinic;
use App\Models\OrthoCase;
use App\Models\OrthoControl;
use App\Models\OrthoSettings;
use App\Models\Patient;
use App\Models\PatientFile;
use App\Models\Recall;
use App\Models\TreatmentPlan;
use App\Models\TreatmentPlanItem;
use App\Models\User;
use App\Services\MediaService;
use App\Services\OrthodonticsService;
use App\Support\OrthoCatalog;
use Carbon\CarbonImmutable;
use Database\Seeders\Permissions\MediaPermissionsSeeder;
use Database\Seeders\Permissions\OrthodonticsPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(MediaPermissionsSeeder::class);
    $this->seed(OrthodonticsPermissionsSeeder::class);

    $this->dentist = User::factory()->create(['name' => 'Dra. Ortiz'])->assignRole(UserRole::Dentist->value);
    $this->actingAs($this->dentist);
    $this->ortho = app(OrthodonticsService::class);
    $this->patient = Patient::factory()->create();
});

function orthoCase(array $data = []): OrthoCase
{
    return app(OrthodonticsService::class)->createCase(test()->patient, $data + ['appliance_type' => 'brackets_metal'], auth()->id());
}

/** Control con fecha concreta (hora de Lima). */
function orthoControlAt(OrthoCase $case, string $localDateTime, array $data = []): OrthoControl
{
    return app(OrthodonticsService::class)->registerControl($case, $data + ['performed_at' => $localDateTime], auth()->id());
}

function orthoAppointment(Patient $patient, User $dentist, string $utc): Appointment
{
    $start = CarbonImmutable::parse($utc, 'UTC');

    return Appointment::query()->create([
        'clinic_id' => $dentist->clinic_id,
        'public_code' => strtoupper(substr(bin2hex(random_bytes(4)), 0, 8)),
        'patient_id' => $patient->id,
        'dentist_id' => $dentist->id,
        'starts_at' => $start,
        'ends_at' => $start->addHour(),
        'status' => AppointmentStatus::Scheduled,
        'source' => AppointmentSource::Staff,
    ]);
}

// ── Casos ─────────────────────────────────────────────────────────────

test('abre un caso activo con los datos de la referencia y lo audita', function () {
    $case = orthoCase([
        'appliance_type' => 'aligners',
        'start_date' => '2026-06-15',
        'estimated_months' => '18',
        'professional_id' => (string) $this->dentist->id,
        'diagnosis_notes' => '  Clase II div. 1  ',
    ]);

    expect($case->status)->toBe(OrthoCaseStatus::Active)
        ->and($case->appliance_type)->toBe(OrthoApplianceType::Aligners)
        ->and($case->start_date->toDateString())->toBe('2026-06-15')
        ->and($case->estimated_months)->toBe(18)
        ->and($case->professional_id)->toBe($this->dentist->id)
        ->and($case->diagnosis_notes)->toBe('Clase II div. 1')
        ->and($case->clinic_id)->toBe($this->dentist->clinic_id)
        ->and($case->current_upper_wire)->toBeNull()
        ->and(AuditLog::query()->where('action', 'ortho_case.created')->count())->toBe(1);
});

test('la fecha de inicio por defecto es hoy en Lima y se validan aparato, meses y ortodoncista', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-05 03:00', 'UTC')); // 4 dic 22:00 en Lima
    expect(orthoCase()->start_date->toDateString())->toBe('2026-12-04');

    expect(fn () => orthoCase(['appliance_type' => 'invisible']))->toThrow(ValidationException::class);
    expect(fn () => orthoCase(['estimated_months' => '0']))->toThrow(ValidationException::class);
    expect(fn () => orthoCase(['estimated_months' => '121']))->toThrow(ValidationException::class);

    $reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);
    try {
        orthoCase(['professional_id' => $reception->id]);
        $this->fail('Debió rechazar a un usuario que no es odontólogo.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('professional_id');
    }

    $inactive = User::factory()->create(['is_active' => false])->assignRole(UserRole::Dentist->value);
    expect(fn () => orthoCase(['professional_id' => $inactive->id]))->toThrow(ValidationException::class);
    expect(OrthoCase::query()->count())->toBe(1);
});

test('un paciente puede tener varios casos y la edición es parcial', function () {
    $first = orthoCase(['start_date' => '2025-01-10', 'estimated_months' => 12, 'diagnosis_notes' => 'Apiñamiento']);
    orthoCase(['appliance_type' => 'retention', 'start_date' => '2026-02-01']);

    expect($this->ortho->cases($this->patient->id)->pluck('id')->last())->toBe($first->id);

    $updated = $this->ortho->updateCase($first, ['estimated_months' => '24']);
    expect($updated->estimated_months)->toBe(24)
        ->and($updated->diagnosis_notes)->toBe('Apiñamiento')
        ->and($updated->appliance_type)->toBe(OrthoApplianceType::BracketsMetal);
});

// ── Estados ───────────────────────────────────────────────────────────

test('máquina de estados explícita: solo las transiciones de la referencia', function () {
    $case = orthoCase();

    $case = $this->ortho->changeStatus($case, 'paused', 'Viaje');
    expect($case->status)->toBe(OrthoCaseStatus::Paused)->and($case->status_note)->toBe('Viaje')->and($case->finished_at)->toBeNull();

    // Mismo estado = solo actualizar el motivo.
    $case = $this->ortho->changeStatus($case, 'paused', 'Viaje largo');
    expect($case->status)->toBe(OrthoCaseStatus::Paused)->and($case->status_note)->toBe('Viaje largo');

    $case = $this->ortho->changeStatus($case, 'active');
    $case = $this->ortho->changeStatus($case, 'finished');
    expect($case->finished_at)->not->toBeNull();

    // Finalizado solo reabre a activo.
    expect(fn () => $this->ortho->changeStatus($case, 'paused'))->toThrow(ValidationException::class);
    expect(fn () => $this->ortho->changeStatus($case, 'transferred_out'))->toThrow(ValidationException::class);

    $other = orthoCase();
    $other = $this->ortho->changeStatus($other, 'transferred_out');
    // Derivado es terminal.
    foreach (['active', 'paused', 'finished'] as $to) {
        expect(fn () => $this->ortho->changeStatus($other, $to))->toThrow(ValidationException::class);
    }
    expect(fn () => $this->ortho->changeStatus($other, 'cerrado'))->toThrow(ValidationException::class);
    expect(AuditLog::query()->where('action', 'ortho_case.status_changed')->count())->toBe(5);
});

test('finished_at se marca al terminar y no se borra al reabrir; reabrir marca reopened_at', function () {
    $case = orthoCase();
    $this->travelTo(CarbonImmutable::parse('2026-10-01 15:00', 'UTC'));
    $case = $this->ortho->changeStatus($case, 'finished');
    expect($case->finished_at->toDateTimeString())->toBe('2026-10-01 15:00:00');

    $this->travelTo(CarbonImmutable::parse('2026-11-01 15:00', 'UTC'));
    $case = $this->ortho->changeStatus($case, 'active');
    expect($case->finished_at->toDateTimeString())->toBe('2026-10-01 15:00:00')
        ->and($case->reopened_at->toDateTimeString())->toBe('2026-11-01 15:00:00');

    $this->travelTo(CarbonImmutable::parse('2026-12-01 15:00', 'UTC'));
    $case = $this->ortho->changeStatus($case, 'finished');
    expect($case->finished_at->toDateTimeString())->toBe('2026-12-01 15:00:00');
});

test('mes X de ~N se cuenta desde el inicio y se congela al finalizar', function () {
    $case = orthoCase(['start_date' => '2026-01-15', 'estimated_months' => 24]);

    expect($this->ortho->monthIndex($case, CarbonImmutable::parse('2026-01-15')))->toBe(1)
        ->and($this->ortho->monthIndex($case, CarbonImmutable::parse('2026-02-14')))->toBe(1)
        ->and($this->ortho->monthIndex($case, CarbonImmutable::parse('2026-02-15')))->toBe(2)
        ->and($this->ortho->monthIndex($case, CarbonImmutable::parse('2026-12-20')))->toBe(12);

    $this->travelTo(CarbonImmutable::parse('2026-06-20 15:00', 'UTC'));
    $case = $this->ortho->changeStatus($case, 'finished');
    expect($this->ortho->monthIndex($case, CarbonImmutable::parse('2027-06-01')))->toBe(6);
});

// ── Controles ─────────────────────────────────────────────────────────

test('registrar control: arcos en boca, arco vacío conserva el actual y próximo control calculado', function () {
    $case = orthoCase();

    $c1 = orthoControlAt($case, '2026-11-02T10:00', [
        'upper_wire' => 'NiTi .014', 'lower_wire' => 'NiTi .012',
        'procedures' => ['power_chain', 'ligature_change', 'power_chain', ''],
        'hygiene' => 'fair', 'notes' => 'Indicar elásticos', 'next_control_weeks' => 4,
    ]);
    expect($c1->performed_by)->toBe($this->dentist->id)
        ->and($c1->procedures)->toBe(['power_chain', 'ligature_change'])
        ->and($c1->hygiene)->toBe(OrthoHygiene::Fair)
        ->and($c1->nextDue()->toDateString())->toBe('2026-11-30');

    orthoControlAt($case, '2026-11-30T10:00', ['upper_wire' => 'NiTi .016', 'lower_wire' => '']);

    $case->refresh();
    expect($case->current_upper_wire)->toBe('NiTi .016')
        ->and($case->current_lower_wire)->toBe('NiTi .012');

    $stats = $this->ortho->annotate([$case])[$case->id];
    expect($stats['control_count'])->toBe(2)
        ->and($stats['next_due'])->toBeNull(); // el último control no fijó próximo
});

test('el próximo control usa la fecha de Lima del control', function () {
    $case = orthoCase();
    // 23:30 del 1 dic en Lima = 04:30 UTC del 2 dic.
    $control = orthoControlAt($case, '2026-12-01T23:30', ['next_control_weeks' => 1]);

    expect($control->performed_at->toDateTimeString())->toBe('2026-12-02 04:30:00')
        ->and($control->nextDue()->toDateString())->toBe('2026-12-08');
});

test('no se registran controles en casos finalizados o derivados', function () {
    $finished = $this->ortho->changeStatus(orthoCase(), 'finished');
    $transferred = $this->ortho->changeStatus(orthoCase(), 'transferred_out');

    expect(fn () => orthoControlAt($finished, '2026-11-01T10:00'))->toThrow(ValidationException::class)
        ->and(fn () => orthoControlAt($transferred, '2026-11-01T10:00'))->toThrow(ValidationException::class)
        ->and(OrthoControl::query()->count())->toBe(0);

    // Reabierto, vuelve a aceptar controles.
    $reopened = $this->ortho->changeStatus($finished, 'active');
    orthoControlAt($reopened, '2026-11-01T10:00');
    expect(OrthoControl::query()->count())->toBe(1);
});

test('valida los campos del control y la cita del mismo paciente', function () {
    $case = orthoCase();

    foreach ([
        ['upper_wire' => str_repeat('x', 41)],
        ['next_control_weeks' => 53],
        ['next_control_weeks' => 0],
        ['hygiene' => 'excelente'],
        ['aligner_number' => 0],
        ['procedures' => array_map(fn ($i) => 'p'.$i, range(1, 51))],
    ] as $bad) {
        expect(fn () => orthoControlAt($case, '2026-11-01T10:00', $bad))->toThrow(ValidationException::class);
    }

    $otherPatient = Patient::factory()->create();
    $foreignAppt = orthoAppointment($otherPatient, $this->dentist, '2026-12-20 15:00');
    expect(fn () => orthoControlAt($case, '2026-11-01T10:00', ['appointment_id' => $foreignAppt->id]))->toThrow(ValidationException::class);

    $ownAppt = orthoAppointment($this->patient, $this->dentist, '2026-12-20 15:00');
    $ok = orthoControlAt($case, '2026-11-01T10:00', ['appointment_id' => (string) $ownAppt->id, 'procedures' => ['Arco personalizado de la clínica']]);
    expect($ok->appointment_id)->toBe($ownAppt->id)
        ->and($ok->procedures)->toBe(['Arco personalizado de la clínica'])
        ->and(OrthoControl::query()->count())->toBe(1);
});

test('editar un control re-deriva los arcos en boca desde el historial y no mueve el recordatorio', function () {
    $case = orthoCase();
    orthoControlAt($case, '2026-10-01T10:00', ['upper_wire' => 'NiTi .014', 'lower_wire' => 'NiTi .014']);
    $last = orthoControlAt($case, '2026-11-01T10:00', ['upper_wire' => 'NiTi .018', 'next_control_weeks' => 4]);
    expect($case->fresh()->current_upper_wire)->toBe('NiTi .018');
    $recallDue = Recall::query()->sole()->due_date;

    $this->ortho->updateControl($last, ['upper_wire' => null, 'next_control_weeks' => 8]);

    $case->refresh();
    expect($case->current_upper_wire)->toBe('NiTi .014')
        ->and($case->current_lower_wire)->toBe('NiTi .014')
        ->and($last->fresh()->next_control_weeks)->toBe(8)
        ->and(Recall::query()->sole()->due_date)->toEqual($recallDue)
        ->and(AuditLog::query()->where('action', 'ortho_control.updated')->count())->toBe(1);
});

// ── Recordatorio (recall) ─────────────────────────────────────────────

test('el control con semanas crea o mueve el recordatorio ortho_review; en pausa no', function () {
    $this->ortho->createCase($this->patient, ['appliance_type' => 'brackets_metal', 'professional_id' => $this->dentist->id]);
    $case = OrthoCase::query()->sole();

    orthoControlAt($case, '2026-11-02T10:00', ['next_control_weeks' => 4]);
    $recall = Recall::query()->sole();
    expect($recall->reason)->toBe(RecallReason::OrthoReview)
        ->and($recall->due_date->toDateString())->toBe('2026-11-30')
        ->and($recall->due_month->toDateString())->toBe('2026-11-01')
        ->and($recall->assigned_professional_id)->toBe($this->dentist->id)
        ->and($recall->recommended_by)->toBe($this->dentist->id);

    // Otro control: el recordatorio activo se mueve (sin duplicar).
    orthoControlAt($case, '2026-11-30T10:00', ['next_control_weeks' => 6]);
    expect(Recall::query()->count())->toBe(1)
        ->and(Recall::query()->sole()->due_date->toDateString())->toBe('2027-01-11');

    // Sin semanas: no toca el recordatorio.
    orthoControlAt($case, '2026-12-02T10:00');
    expect(Recall::query()->sole()->due_date->toDateString())->toBe('2027-01-11');

    // En pausa se registra el control pero no se genera recordatorio.
    $paused = $this->ortho->changeStatus($case, 'paused');
    orthoControlAt($paused, '2026-12-03T10:00', ['next_control_weeks' => 3]);
    expect(Recall::query()->sole()->due_date->toDateString())->toBe('2027-01-11')
        ->and(OrthoControl::query()->count())->toBe(4);
});

// ── Bandeja ───────────────────────────────────────────────────────────

test('pestañas de la bandeja: activos, vencidos, sin próximo control y finalizados', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-04 15:00', 'UTC'));

    $overdue = orthoCase();
    orthoControlAt($overdue, '2026-10-01T10:00', ['next_control_weeks' => 4]); // vence 29/10
    $upcoming = orthoCase();
    orthoControlAt($upcoming, '2026-12-01T10:00', ['next_control_weeks' => 4]); // vence 29/12
    $unscheduled = orthoCase();
    $paused = $this->ortho->changeStatus(orthoCase(), 'paused');
    $finished = orthoCase();
    orthoControlAt($finished, '2026-09-01T10:00', ['next_control_weeks' => 4]);
    $finished = $this->ortho->changeStatus($finished, 'finished');
    $transferred = $this->ortho->changeStatus(orthoCase(), 'transferred_out');

    $cases = $this->ortho->cases();
    $stats = $this->ortho->annotate($cases);
    $ids = fn (string $tab) => $this->ortho->filterInbox($cases, $stats, $tab)->pluck('id')->sort()->values()->all();

    expect($ids('active'))->toBe(collect([$overdue->id, $upcoming->id, $unscheduled->id, $paused->id])->sort()->values()->all())
        ->and($ids('overdue'))->toBe([$overdue->id])
        ->and($ids('unscheduled'))->toBe(collect([$unscheduled->id, $paused->id])->sort()->values()->all())
        ->and($ids('finished'))->toBe(collect([$finished->id, $transferred->id])->sort()->values()->all());

    expect(fn () => $this->ortho->cases(null, 'cerrado'))->toThrow(ValidationException::class);
});

test('la bandeja muestra pestañas con conteo y abre la ficha del caso', function () {
    $case = orthoCase(['estimated_months' => 20]);
    orthoControlAt($case, '2026-11-02T10:00', ['upper_wire' => 'NiTi .016', 'procedures' => ['power_chain'], 'hygiene' => 'good', 'next_control_weeks' => 4]);

    Volt::test('pages.orthodontics.index')
        ->assertSee('Ortodoncia')
        ->assertSee('Control vencido')
        ->assertSee($this->patient->full_name)
        ->call('select', $case->id)
        ->assertSet('selectedId', $case->id)
        ->assertSeeLivewire('orthodontics.case-sheet');

    Volt::test('orthodontics.case-sheet', ['caseId' => $case->id])
        ->assertSee('En boca actualmente')
        ->assertSee('↑ NiTi .016')
        ->assertSee('Sin arco registrado')
        ->assertSee('Cadeneta')
        ->assertSee('Higiene buena')
        ->assertSee('Controles (1)')
        ->assertSeeHtml('data-testid="ortho-mes"');

    $this->get(route('orthodontics.index', ['caso' => $case->id]))->assertOk()->assertSee('En boca actualmente');
});

// ── Pantallas ─────────────────────────────────────────────────────────

test('pantalla del paciente: abre un caso y registra un control con chips', function () {
    Volt::test('pages.orthodontics.patient', ['patient' => $this->patient])
        ->assertSee('Sin caso de ortodoncia.')
        ->call('openNew')
        ->call('setAppliance', 'self_ligating')
        ->set('form.estimated_months', '20')
        ->set('form.professional_id', (string) $this->dentist->id)
        ->set('form.diagnosis_notes', 'Mordida abierta')
        ->call('createCase')
        ->assertHasNoErrors()
        ->assertSee('Caso de ortodoncia abierto.');

    $case = OrthoCase::query()->sole();
    expect($case->appliance_type)->toBe(OrthoApplianceType::SelfLigating);

    Volt::test('orthodontics.case-sheet', ['caseId' => $case->id])
        ->assertSee('Mordida abierta')
        ->call('openPanel', 'control')
        ->call('toggleWire', 'upper', 'NiTi .014')
        ->call('toggleWire', 'lower', 'Steel .016')
        ->call('toggleProcedure', 'ipr')
        ->call('toggleProcedure', 'bite_turbos')
        ->call('toggleProcedure', 'ipr')
        ->call('setHygiene', 'poor')
        ->set('ctl.notes', 'Mejorar cepillado')
        ->call('setWeeks', '6')
        ->call('saveControl')
        ->assertHasNoErrors()
        ->assertSee('Control registrado.')
        ->assertSee('Topes de mordida')
        ->assertSee('Higiene deficiente')
        ->assertSee('Mejorar cepillado');

    $control = OrthoControl::query()->sole();
    expect($control->upper_wire)->toBe('NiTi .014')
        ->and($control->lower_wire)->toBe('Steel .016')
        ->and($control->procedures)->toBe(['bite_turbos'])
        ->and($control->hygiene)->toBe(OrthoHygiene::Poor)
        ->and($control->next_control_weeks)->toBe(6);
});

test('la ficha cambia de estado solo a los permitidos y muestra el error en español', function () {
    $case = $this->ortho->changeStatus(orthoCase(), 'transferred_out');

    Volt::test('orthodontics.case-sheet', ['caseId' => $case->id])
        ->assertDontSeeHtml('data-testid="ortho-registrar-control"')
        ->call('openPanel', 'status')
        ->set('newStatus', 'active')
        ->call('saveStatus')
        ->assertHasErrors(['statusForm.status']);

    expect($case->fresh()->status)->toBe(OrthoCaseStatus::TransferredOut);
});

test('el número de alineador solo se pide en casos de alineadores', function () {
    $brackets = orthoCase();
    $aligners = orthoCase(['appliance_type' => 'aligners']);

    Volt::test('orthodontics.case-sheet', ['caseId' => $brackets->id])->call('openPanel', 'control')->assertDontSee('Número de alineador');
    Volt::test('orthodontics.case-sheet', ['caseId' => $aligners->id])->call('openPanel', 'control')->assertSee('Número de alineador')
        ->set('ctl.aligner_number', '7')->call('saveControl')->assertHasNoErrors();

    expect(OrthoControl::query()->sole()->aligner_number)->toBe(7);
});

// ── Plan de tratamiento ───────────────────────────────────────────────

test('vincula un plan del mismo paciente (uno por caso) y sugiere cerrarlo al derivar', function () {
    $case = orthoCase();
    $plan = TreatmentPlan::query()->create(['patient_id' => $this->patient->id, 'title' => 'Ortodoncia fija', 'status' => TreatmentPlanStatus::Active]);
    $item = TreatmentPlanItem::query()->create(['plan_id' => $plan->id, 'description' => 'Ortodoncia brackets metálicos', 'unit_price' => '3500.00']);

    $otherPatient = Patient::factory()->create();
    $foreignPlan = TreatmentPlan::query()->create(['patient_id' => $otherPatient->id, 'title' => 'Ajeno', 'status' => TreatmentPlanStatus::Draft]);
    $foreignItem = TreatmentPlanItem::query()->create(['plan_id' => $foreignPlan->id, 'description' => 'X', 'unit_price' => '10.00']);

    expect(fn () => $this->ortho->linkPlan($case, $foreignPlan->id, $foreignItem->id))->toThrow(ValidationException::class)
        ->and(fn () => $this->ortho->linkPlan($case, $plan->id, $foreignItem->id))->toThrow(ValidationException::class);

    $case = $this->ortho->linkPlan($case, $plan->id, $item->id);
    expect($case->treatment_plan_id)->toBe($plan->id)->and($case->plan_item_id)->toBe($item->id);

    $second = orthoCase();
    expect(fn () => $this->ortho->linkPlan($second, $plan->id, $item->id))->toThrow(ValidationException::class);

    expect($this->ortho->planCloseSuggested($case))->toBeFalse();
    $case = $this->ortho->changeStatus($case, 'transferred_out');
    expect($this->ortho->planCloseSuggested($case))->toBeTrue();

    Volt::test('orthodontics.case-sheet', ['caseId' => $case->id])
        ->assertSee('Ortodoncia fija')
        ->assertSee('considera cerrar el plan')
        ->call('unlinkPlan');
    expect($case->fresh()->treatment_plan_id)->toBeNull();
});

// ── Catálogos ─────────────────────────────────────────────────────────

test('los catálogos se siembran al primer uso con los de la referencia y se editan por línea', function () {
    expect(OrthoSettings::query()->count())->toBe(0);
    $settings = $this->ortho->settings();
    expect($settings->wires)->toBe(OrthoCatalog::WIRES)
        ->and($settings->procedures)->toBe(array_keys(OrthoCatalog::PROCEDURES))
        ->and($this->ortho->settings()->id)->toBe($settings->id);

    $saved = $this->ortho->updateSettings("NiTi .014\n\n  Steel .018  \nNiTi .014", "Cadeneta\nElásticos clase II\nMini tornillo");
    expect($saved->wires)->toBe(['NiTi .014', 'Steel .018'])
        ->and($saved->procedures)->toBe(['power_chain', 'elastics_class_2', 'Mini tornillo']);

    expect(fn () => $this->ortho->updateSettings([str_repeat('a', 41)], []))->toThrow(ValidationException::class);

    $many = implode("\n", array_map(fn ($i) => 'Arco '.$i, range(1, 130)));
    expect(count($this->ortho->updateSettings($many, [])->wires))->toBe(100);

    Volt::test('pages.orthodontics.index')
        ->call('openSettings')
        ->assertSet('editProcedures', '')
        ->set('editProcedures', "Ligadura metálica\nIPR propio")
        ->call('saveSettings')
        ->assertHasNoErrors()
        ->assertSee('Catálogos guardados.');
    expect(OrthoSettings::query()->sole()->procedures)->toBe(['metal_ligature', 'IPR propio']);
});

// ── Fotos ─────────────────────────────────────────────────────────────

test('subir foto la guarda en la galería del paciente y la vincula al caso; archivada no cuenta', function () {
    Storage::fake('local');
    $case = orthoCase();

    $file = $this->ortho->addPhoto($case, UploadedFile::fake()->image('avance.jpg', 400, 300), $this->dentist->id);

    expect($file->patient_id)->toBe($this->patient->id)
        ->and($file->category->value)->toBe('photo')
        ->and($file->media_category?->value)->toBe('clinical')
        ->and($file->media_subtype)->toBe('progress')
        ->and($file->tags)->toBe(['ortodoncia'])
        ->and($case->photos()->count())->toBe(1);
    Storage::disk('local')->assertExists($file->path);

    expect(fn () => $this->ortho->addPhoto($case, UploadedFile::fake()->create('informe.pdf', 10, 'application/pdf')))->toThrow(ValidationException::class);

    Volt::test('orthodontics.case-sheet', ['caseId' => $case->id])->assertSee('Fotos (1)');

    app(MediaService::class)->archive($file);
    expect($case->photos()->count())->toBe(0)
        ->and(PatientFile::withTrashed()->count())->toBe(1);
});

test('subir foto desde la ficha', function () {
    Storage::fake('local');
    $case = orthoCase();

    Volt::test('orthodontics.case-sheet', ['caseId' => $case->id])
        ->set('photo', UploadedFile::fake()->image('control.png', 200, 200))
        ->assertHasNoErrors()
        ->assertSee('Fotos (1)');

    expect($case->photos()->count())->toBe(1);
});

// ── Permisos y aislamiento ────────────────────────────────────────────

test('permisos: recepción solo lee y sin historia clínica no ve diagnóstico ni observaciones', function () {
    $case = orthoCase(['diagnosis_notes' => 'Diagnóstico reservado']);
    orthoControlAt($case, '2026-11-02T10:00', ['notes' => 'Nota clínica reservada', 'upper_wire' => 'NiTi .014']);

    $reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);
    $this->actingAs($reception);

    $this->get(route('orthodontics.index'))->assertOk();
    $this->get(route('patients.orthodontics', $this->patient))->assertOk()
        ->assertSee('NiTi .014')
        ->assertDontSee('Diagnóstico reservado')
        ->assertDontSee('Nota clínica reservada')
        ->assertDontSee('Registrar control')
        ->assertDontSee('Fotos (');

    Volt::test('orthodontics.case-sheet', ['caseId' => $case->id])->call('openPanel', 'control')->assertForbidden();
    Volt::test('pages.orthodontics.patient', ['patient' => $this->patient])->call('openNew')->assertForbidden();
    Volt::test('pages.orthodontics.index')->call('openSettings')->assertForbidden();

    // Recepción con historia clínica asignada sí lo ve.
    $reception->givePermissionTo('clinical.view');
    $this->get(route('patients.orthodontics', $this->patient))->assertSee('Diagnóstico reservado')->assertSee('Nota clínica reservada');
});

test('permisos: asistente abre casos pero no registra controles ni edita catálogos', function () {
    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);
    $this->actingAs($assistant);

    Volt::test('pages.orthodontics.patient', ['patient' => $this->patient])
        ->call('openNew')->call('createCase')->assertHasNoErrors();
    $case = OrthoCase::query()->sole();

    Volt::test('orthodontics.case-sheet', ['caseId' => $case->id])
        ->assertDontSeeHtml('data-testid="ortho-registrar-control"')
        ->call('openPanel', 'status')->set('newStatus', 'paused')->call('saveStatus')->assertHasNoErrors();
    expect($case->fresh()->status)->toBe(OrthoCaseStatus::Paused);

    Volt::test('orthodontics.case-sheet', ['caseId' => $case->id])->call('saveControl')->assertForbidden();
    Volt::test('pages.orthodontics.index')->call('openSettings')->assertForbidden();
});

test('sin permiso de ortodoncia no entra y el menú y la ficha muestran el acceso según permiso', function () {
    $nobody = User::factory()->create();
    $this->actingAs($nobody)->get(route('orthodontics.index'))->assertForbidden();

    $this->actingAs($this->dentist);
    $this->get(route('patients.show', $this->patient))->assertSee('data-testid="ficha-ortodoncia"', false);
    $this->get(route('dashboard'))->assertSee(route('orthodontics.index'), false);
});

test('aislamiento: otra clínica no ve casos, controles ni la pantalla del paciente', function () {
    $case = orthoCase();
    orthoControlAt($case, '2026-11-02T10:00');

    $other = Clinic::query()->create(['trade_name' => 'Otra clínica']);
    $foreign = User::factory()->create(['clinic_id' => $other->id])->assignRole(UserRole::Admin->value);
    $this->actingAs($foreign);

    expect(OrthoCase::query()->find($case->id))->toBeNull()
        ->and(OrthoControl::query()->count())->toBe(0)
        ->and(app(OrthodonticsService::class)->cases())->toHaveCount(0);
    $this->get(route('patients.orthodontics', $this->patient))->assertNotFound();
    $this->get(route('orthodontics.index', ['caso' => $case->id]))->assertOk()->assertDontSee('En boca actualmente');

    // Su catálogo es propio.
    expect(app(OrthodonticsService::class)->settings()->clinic_id)->toBe($other->id);
});

test('subir foto exige clinical.edit además de media.documents.write, como la galería', function () {
    Storage::fake('local');
    $case = orthoCase();

    $viewer = User::factory()->create()->givePermissionTo(['orthodontics.cases.read', 'patients.view', 'clinical.view', 'media.documents.read', 'media.documents.write']);
    $this->actingAs($viewer);

    Volt::test('orthodontics.case-sheet', ['caseId' => $case->id])
        ->assertSee('Fotos (0)')
        ->assertDontSeeHtml('data-testid="ortho-foto"')
        ->set('photo', UploadedFile::fake()->image('x.png', 50, 50))
        ->assertForbidden();

    expect(PatientFile::query()->count())->toBe(0);
});

test('sin historia clínica no se escriben observaciones, otros procedimientos ni motivo de estado', function () {
    $case = $this->ortho->changeStatus(orthoCase(), 'paused', 'Motivo clínico previo');

    $writer = User::factory()->create()->givePermissionTo(['orthodontics.cases.read', 'orthodontics.cases.write', 'orthodontics.controls.write', 'patients.view']);
    $this->actingAs($writer);

    Volt::test('orthodontics.case-sheet', ['caseId' => $case->id])
        ->call('openPanel', 'control')
        ->assertDontSee('Otros procedimientos')
        ->assertDontSee('Observaciones / indicaciones')
        ->set('ctl.notes', 'Intento de nota')
        ->set('ctl.procedures_other', 'Intento de otros')
        ->call('saveControl')
        ->assertHasNoErrors()
        ->call('openPanel', 'status')
        ->assertDontSee('Motivo (opcional)')
        ->set('newStatus', 'active')
        ->set('statusNote', 'Intento de motivo')
        ->call('saveStatus')
        ->assertHasNoErrors();

    $control = OrthoControl::query()->sole();
    expect($control->notes)->toBeNull()
        ->and($control->procedures_other)->toBeNull()
        ->and($case->fresh()->status)->toBe(OrthoCaseStatus::Active)
        ->and($case->fresh()->status_note)->toBe('Motivo clínico previo');
});

test('un paciente eliminado (soft delete) no rompe la bandeja', function () {
    $case = orthoCase();
    $this->patient->delete();

    expect($this->ortho->cases())->toHaveCount(0);
    Volt::test('pages.orthodontics.index')->set('selectedId', $case->id)->assertSet('selectedId', null)->assertSee('No hay casos en esta vista.');
});

test('el texto clínico se guarda cifrado y no se copia a la auditoría', function () {
    $case = orthoCase(['diagnosis_notes' => 'Diagnóstico secreto']);
    $control = orthoControlAt($case, '2026-11-02T10:00', ['notes' => 'Nota secreta', 'procedures_other' => 'Otro secreto']);
    $this->ortho->updateCase($case, ['diagnosis_notes' => 'Diagnóstico nuevo']);
    $this->ortho->changeStatus($case, 'paused', 'Motivo secreto');

    $rawCase = DB::table('ortho_cases')->where('id', $case->id)->first();
    $rawControl = DB::table('ortho_controls')->where('id', $control->id)->first();
    expect($rawCase->diagnosis_notes)->not->toContain('Diagnóstico')
        ->and($rawCase->status_note)->not->toContain('Motivo')
        ->and($rawControl->notes)->not->toContain('Nota')
        ->and($rawControl->procedures_other)->not->toContain('Otro')
        ->and($case->fresh()->diagnosis_notes)->toBe('Diagnóstico nuevo');

    $audit = AuditLog::query()->whereIn('action', ['ortho_case.updated', 'ortho_case.status_changed'])->get()->toJson();
    expect($audit)->not->toContain('secreto')->not->toContain('Diagnóstico nuevo');
});

test('editar un caso cuyo ortodoncista ya no está activo no lo bloquea; elegir otro inválido sí', function () {
    $pro = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $case = orthoCase(['professional_id' => $pro->id]);
    $pro->forceFill(['is_active' => false])->save();

    $updated = $this->ortho->updateCase($case, ['professional_id' => (string) $pro->id, 'estimated_months' => '30']);
    expect($updated->estimated_months)->toBe(30)->and($updated->professional_id)->toBe($pro->id);

    $other = User::factory()->create(['is_active' => false])->assignRole(UserRole::Dentist->value);
    expect(fn () => $this->ortho->updateCase($case, ['professional_id' => $other->id]))->toThrow(ValidationException::class);
});

test('al vincular plan solo se listan tratamientos de planes del mismo paciente', function () {
    $case = orthoCase();
    $foreignPlan = TreatmentPlan::query()->create(['patient_id' => Patient::factory()->create()->id, 'title' => 'Ajeno', 'status' => TreatmentPlanStatus::Draft]);
    TreatmentPlanItem::query()->create(['plan_id' => $foreignPlan->id, 'description' => 'Tratamiento de otro paciente', 'unit_price' => '10.00']);

    Volt::test('orthodontics.case-sheet', ['caseId' => $case->id])
        ->call('openPanel', 'plan')
        ->set('planId', (string) $foreignPlan->id)
        ->assertDontSee('Tratamiento de otro paciente');
});

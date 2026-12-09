<?php

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\ExpenseCategory;
use App\Enums\PatientStatus;
use App\Enums\PaymentMethod;
use App\Enums\QuoteStatus;
use App\Enums\Sex;
use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\Expense;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\Room;
use App\Models\Service;
use App\Models\User;
use App\Reports\BillingReport;
use App\Reports\BudgetReport;
use App\Reports\ExpenseReport;
use App\Reports\PatientReport;
use App\Reports\ReportRange;
use App\Reports\ReportSections;
use App\Reports\SchedulingReport;
use App\Services\PaymentService;
use App\Support\ClinicClock;
use App\Support\ClinicContext;
use Carbon\CarbonImmutable;
use Database\Seeders\Permissions\CashPermissionsSeeder;
use Database\Seeders\Permissions\ExpensesPermissionsSeeder;
use Database\Seeders\Permissions\ReportsPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\ServiceCatalogSeeder;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CashPermissionsSeeder::class);
    $this->seed(ExpensesPermissionsSeeder::class);
    $this->seed(ReportsPermissionsSeeder::class);

    $this->admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->dentist = User::factory()->create(['name' => 'Dra. Ríos'])->assignRole(UserRole::Dentist->value);
    $this->actingAs($this->admin);
    ClinicContext::set((int) $this->admin->clinic_id);

    $this->range = ReportRange::make('2026-11-01', '2026-11-30');
});

function reportAppointment(Patient $patient, User $dentist, string $ymdHi, AppointmentStatus $status, array $extra = []): Appointment
{
    $start = CarbonImmutable::parse($ymdHi, ClinicClock::timezone())->utc();

    return Appointment::query()->create(array_merge([
        'clinic_id' => $dentist->clinic_id,
        'public_code' => strtoupper(substr(bin2hex(random_bytes(4)), 0, 8)),
        'patient_id' => $patient->id,
        'dentist_id' => $dentist->id,
        'starts_at' => $start,
        'ends_at' => $start->addMinutes(30),
        'status' => $status,
        'source' => AppointmentSource::Staff,
    ], $extra));
}

function reportPayment(Patient $patient, string $amount, PaymentMethod $method, string $ymd): Payment
{
    return app(PaymentService::class)->register([
        'patient_id' => $patient->id,
        'amount' => $amount,
        'method' => $method,
        'reference' => 'OP-'.random_int(1000, 9999),
        'paid_date' => $ymd,
    ]);
}

test('rango: valida fechas, rechaza invertido y usa horas de Lima', function () {
    expect(ReportRange::error('2026-02-30', '2026-03-01'))->toBe('Las fechas no son válidas.')
        ->and(ReportRange::error('2026-11-20', '2026-11-01'))->toContain('posterior')
        ->and(ReportRange::error('2026-11-01', '2026-11-30'))->toBeNull()
        ->and($this->range->start->format('Y-m-d H:i'))->toBe('2026-11-01 05:00')
        ->and($this->range->end->format('Y-m-d H:i'))->toBe('2026-12-01 05:00');
});

test('cobros: total, ticket promedio, anulados, por método y por mes (hora de Lima)', function () {
    $patient = Patient::factory()->create();
    reportPayment($patient, '100.00', PaymentMethod::Yape, '2026-11-05');
    reportPayment($patient, '50.50', PaymentMethod::Transfer, '2026-11-30');
    reportPayment($patient, '20.00', PaymentMethod::Yape, '2026-12-01'); // fuera de rango
    $voided = reportPayment($patient, '30.00', PaymentMethod::Card, '2026-11-10');
    $voided->forceFill(['status' => 'voided', 'voided_at' => now()])->save();

    $data = app(BillingReport::class)->collections($this->range);

    expect($data['summary'])->toMatchArray([
        'total' => '150.50', 'count' => 2, 'average' => '75.25', 'voided_total' => '30.00', 'voided_count' => 1,
    ])
        ->and($data['by_method'][0])->toMatchArray(['label' => PaymentMethod::Yape->label(), 'total' => '100.00', 'count' => 1])
        ->and($data['by_month'])->toBe([['month' => '2026-11', 'total' => '150.50', 'count' => 2]]);
});

test('por cobrar: saldo de presupuestos aprobados por tramos de antigüedad', function () {
    $a = Patient::factory()->create();
    $b = Patient::factory()->create();
    $today = ClinicClock::today();

    Quote::factory()->accepted('300.00')->create(['patient_id' => $a->id, 'accepted_at' => $today->subDays(10)->setTime(12, 0)->utc()]);
    Quote::factory()->accepted('200.00')->create(['patient_id' => $b->id, 'paid_total' => '50.00', 'accepted_at' => $today->subDays(45)->setTime(12, 0)->utc()]);
    Quote::factory()->accepted('100.00')->create(['patient_id' => $b->id, 'accepted_at' => $today->subDays(120)->setTime(12, 0)->utc()]);
    Quote::factory()->accepted('80.00')->create(['patient_id' => $a->id, 'paid_total' => '80.00']); // pagado
    Quote::factory()->create(['patient_id' => $a->id, 'status' => QuoteStatus::Sent, 'total' => '999.00', 'accepted_at' => null]);

    $data = app(BillingReport::class)->receivables();
    $buckets = collect($data['buckets'])->keyBy('label');

    expect($data['total'])->toBe('550.00')
        ->and($data['count'])->toBe(3)
        ->and($data['patient_count'])->toBe(2)
        ->and($buckets['0-30'])->toMatchArray(['total' => '300.00', 'count' => 1])
        ->and($buckets['31-60'])->toMatchArray(['total' => '150.00', 'count' => 1])
        ->and($buckets['61-90']['count'])->toBe(0)
        ->and($buckets['90+'])->toMatchArray(['total' => '100.00', 'count' => 1, 'patient_count' => 1])
        ->and($data['rows'][0]['days'])->toBe(120);
});

test('presupuestos: creados en el rango, aceptación, por estado, profesional y tratamiento', function () {
    $this->seed(ServiceCatalogSeeder::class);
    $service = Service::query()->first();
    $inRange = CarbonImmutable::parse('2026-11-10 10:00', ClinicClock::timezone())->utc();

    $make = function (QuoteStatus $status, string $total, $createdAt = null) use ($inRange) {
        $quote = Quote::factory()->create(['status' => $status, 'total' => $total, 'created_by' => $this->dentist->id]);
        $quote->forceFill(['created_at' => $createdAt ?? $inRange])->save();

        return $quote;
    };

    $accepted = $make(QuoteStatus::Accepted, '200.00');
    $make(QuoteStatus::Accepted, '100.00');
    $make(QuoteStatus::Rejected, '50.00');
    $make(QuoteStatus::Draft, '10.00');
    $make(QuoteStatus::Sent, '40.00');
    $make(QuoteStatus::Accepted, '900.00', CarbonImmutable::parse('2026-10-31 23:00', ClinicClock::timezone())->utc()); // fuera

    QuoteItem::query()->create([
        'quote_id' => $accepted->id, 'service_id' => $service->id, 'description' => $service->name,
        'quantity' => 2, 'unit_price' => '100.00', 'discount_amount' => '0.00', 'line_total' => '200.00',
    ]);

    $data = app(BudgetReport::class)->run($this->range);

    expect($data['summary'])->toMatchArray([
        'total_created' => 5, 'total_amount' => '400.00', 'accepted_count' => 2, 'accepted_amount' => '300.00',
        'rejected_count' => 1, 'pending_count' => 2, 'acceptance_rate' => 66.7, 'average_value' => '80.00',
    ])
        ->and(collect($data['by_status'])->firstWhere('status', 'accepted'))->toMatchArray(['count' => 2, 'total' => '300.00'])
        ->and($data['by_professional'][0])->toMatchArray(['name' => 'Dra. Ríos', 'count' => 5, 'accepted_count' => 2, 'acceptance_rate' => 66.7])
        ->and($data['by_treatment'][0])->toMatchArray(['name' => $service->name, 'occurrences' => 1, 'quantity' => 2, 'total' => '200.00']);
});

test('agenda: estados, tasas, primeras visitas, odontólogo, consultorio, día y ciclo', function () {
    $room = Room::query()->create(['clinic_id' => $this->admin->clinic_id, 'name' => 'Sillón 1', 'short_code' => 'S1', 'color' => '#0E7C7B']);
    $old = Patient::factory()->create();
    $new = Patient::factory()->create();

    reportAppointment($old, $this->dentist, '2026-10-20 09:00', AppointmentStatus::Completed); // antes del rango
    // Lunes 2026-11-02 23:30 en Lima (martes en UTC): debe contar como lunes.
    $done = reportAppointment($old, $this->dentist, '2026-11-02 23:30', AppointmentStatus::Completed, ['room_id' => $room->id]);
    $done->forceFill([
        'checked_in_at' => $done->starts_at->addMinutes(2),
        'started_at' => $done->starts_at->addMinutes(12),
        'completed_at' => $done->starts_at->addMinutes(52),
    ])->save();
    reportAppointment($new, $this->dentist, '2026-11-03 10:00', AppointmentStatus::NoShow);
    reportAppointment($new, $this->dentist, '2026-11-04 10:00', AppointmentStatus::Cancelled);
    reportAppointment($new, $this->dentist, '2026-11-05 10:00', AppointmentStatus::Scheduled);

    $data = app(SchedulingReport::class)->run($this->range);
    $counts = collect($data['summary']['counts'])->keyBy('status');

    expect($data['summary']['total'])->toBe(4)
        ->and($counts['completed']['count'])->toBe(1)
        ->and($data['summary']['completion_rate'])->toBe(33.3)
        ->and($data['summary']['no_show_rate'])->toBe(33.3)
        ->and($data['first_visits'])->toMatchArray(['new_patients' => 1, 'total_appointments' => 3])
        ->and($data['by_professional'][0])->toMatchArray(['name' => 'Dra. Ríos', 'count' => 4, 'completed' => 1, 'minutes' => 30])
        ->and($data['by_room'][0])->toMatchArray(['name' => 'Sillón 1', 'count' => 1, 'minutes' => 30])
        ->and($data['by_day'][0])->toMatchArray(['day' => 'Lunes', 'count' => 1, 'completed' => 1])
        ->and($data['by_day'][1])->toMatchArray(['day' => 'Martes', 'count' => 1, 'no_show' => 1])
        ->and($data['lifecycle']['waiting'])->toMatchArray(['sample' => 1, 'avg' => 10.0])
        ->and($data['lifecycle']['punctuality'])->toMatchArray(['sample' => 1, 'avg' => 2.0, 'on_time_pct' => 100.0])
        ->and($data['lifecycle']['duration'])->toMatchArray(['sample' => 1, 'avg_delta' => 10.0, 'overrun' => 1, 'under' => 0]);

    $filtered = app(SchedulingReport::class)->filter(null, $room->id)->summary($this->range);
    expect($filtered['total'])->toBe(1);
});

test('pacientes: demografía con «Sin dato» y visitas nuevas vs recurrentes', function () {
    $today = ClinicClock::today();
    $a = Patient::factory()->create(['birth_date' => $today->subYears(10)->toDateString(), 'sex' => Sex::Female->value, 'district' => 'miraflores']);
    $b = Patient::factory()->create(['birth_date' => null, 'sex' => null, 'district' => null]);
    Patient::factory()->create(['birth_date' => $today->subYears(80)->toDateString(), 'status' => PatientStatus::Archived->value]);

    reportAppointment($a, $this->dentist, '2026-10-01 09:00', AppointmentStatus::Completed);
    reportAppointment($a, $this->dentist, '2026-11-10 09:00', AppointmentStatus::Completed);
    reportAppointment($b, $this->dentist, '2026-11-11 09:00', AppointmentStatus::Confirmed);
    reportAppointment($b, $this->dentist, '2026-11-12 09:00', AppointmentStatus::Completed);
    reportAppointment($b, $this->dentist, '2026-11-13 09:00', AppointmentStatus::Cancelled);

    $report = app(PatientReport::class);
    $demo = $report->demographics();
    $bands = collect($demo['age_bands'])->keyBy('band');

    expect($demo['total'])->toBe(2)
        ->and($bands['0-17']['count'])->toBe(1)
        ->and($bands[PatientReport::UNKNOWN]['count'])->toBe(1)
        ->and($bands['75+']['count'])->toBe(0)
        ->and(collect($demo['areas'])->pluck('count', 'area')->all())->toMatchArray(['Miraflores' => 1, PatientReport::UNKNOWN => 1])
        ->and($report->visits($this->range))->toMatchArray([
            'new_patients' => 1, 'returning_patients' => 1, 'total_visits' => 3, 'visits_per_patient' => 1.5,
        ]);
});

test('los reportes no mezclan datos de otra clínica', function () {
    $other = Clinic::query()->create(['trade_name' => 'Remota Reportes']);
    $patient = Patient::factory()->create();
    reportPayment($patient, '10.00', PaymentMethod::Transfer, '2026-11-05');

    (new Payment)->forceFill([
        'clinic_id' => $other->id, 'number' => 'X-1', 'patient_id' => $patient->id, 'amount' => '999.00',
        'method' => 'cash', 'paid_at' => CarbonImmutable::parse('2026-11-06 12:00')->utc(), 'status' => 'valid',
        'received_by' => $this->admin->id,
    ])->save();
    (new Expense)->forceFill([
        'clinic_id' => $other->id, 'expense_date' => '2026-11-06', 'category' => ExpenseCategory::Other->value,
        'description' => 'Ajeno', 'amount' => '500.00', 'method' => PaymentMethod::Cash->value,
    ])->save();

    expect(app(BillingReport::class)->collections($this->range)['summary']['total'])->toBe('10.00')
        ->and(app(ExpenseReport::class)->run($this->range)['total'])->toBe('0.00');
});

test('gastos: total vigente por rubro sin anulados', function () {
    $add = fn (string $amount, ExpenseCategory $cat, ?string $voided = null) => (new Expense)->forceFill([
        'clinic_id' => $this->admin->clinic_id, 'expense_date' => '2026-11-15', 'category' => $cat->value,
        'description' => 'Gasto', 'amount' => $amount, 'method' => PaymentMethod::Cash->value, 'voided_at' => $voided,
    ])->save();
    $add('120.00', ExpenseCategory::Rent);
    $add('30.00', ExpenseCategory::Supplies);
    $add('70.00', ExpenseCategory::Supplies, now()->toDateTimeString());

    $data = app(ExpenseReport::class)->run($this->range);

    expect($data['total'])->toBe('150.00')
        ->and($data['count'])->toBe(2)
        ->and($data['by_category'][0])->toMatchArray(['label' => ExpenseCategory::Rent->label(), 'total' => '120.00']);
});

test('la pantalla muestra pestañas y cada reporte para el administrador', function () {
    $patient = Patient::factory()->create();
    reportPayment($patient, '45.00', PaymentMethod::Plin, ClinicClock::today()->toDateString());

    $page = Volt::test('pages.reports.index')->assertSee('Cobros')->assertSee('Por cobrar')->assertSee('Gastos');

    $page->call('showSection', 'cobros')->assertSet('section', 'cobros')->assertSee('Ticket promedio')->assertSee('S/ 45.00');
    $page->call('showSection', 'por-cobrar')->assertSee('Total por cobrar');
    $page->call('showSection', 'presupuestos')->assertSee('Tasa de aceptación')->assertSee('Planes de tratamiento');
    $page->call('showSection', 'agenda')->assertSee('Primeras visitas')->assertSee('Odontólogo');
    $page->call('showSection', 'pacientes')->assertSee('Pacientes con visita');
    $page->call('showSection', 'gastos')->assertSee('Gastos vigentes');
});

test('presupuestos: una versión reemplazada no cuenta dos veces', function () {
    $at = CarbonImmutable::parse('2026-11-10 10:00', ClinicClock::timezone())->utc();
    $v1 = Quote::factory()->create(['status' => QuoteStatus::Rejected, 'total' => '100.00', 'accepted_at' => null]);
    $v2 = Quote::factory()->create(['patient_id' => $v1->patient_id, 'status' => QuoteStatus::Accepted, 'total' => '90.00', 'version' => 2, 'parent_quote_id' => $v1->id]);
    $v1->forceFill(['created_at' => $at])->save();
    $v2->forceFill(['created_at' => $at->addDay()])->save();

    $s = app(BudgetReport::class)->run($this->range)['summary'];

    expect($s)->toMatchArray(['total_created' => 1, 'total_amount' => '90.00', 'accepted_count' => 1, 'rejected_count' => 0, 'acceptance_rate' => 100.0]);
});

test('el CSV de por cobrar trae todo el detalle aunque pase de 200 filas', function () {
    $patient = Patient::factory()->create();
    Quote::factory()->count(205)->accepted('10.00')->create(['patient_id' => $patient->id]);

    $csv = $this->get(route('reports.export', ['desde' => '2026-11-01', 'hasta' => '2026-11-30', 'seccion' => 'por-cobrar']))->streamedContent();

    expect(substr_count($csv, "\ndetalle,"))->toBe(205)
        ->and($csv)->toContain('resumen,"Saldo por cobrar",205,2050.00');
});

test('una fecha imposible en una pestaña muestra aviso en vez de fallar', function () {
    Volt::test('pages.reports.index')
        ->call('showSection', 'cobros')
        ->set('from', '2026-02-31')
        ->set('to', '2026-03-05')
        ->assertOk()
        ->assertSee('Las fechas no son válidas.')
        ->assertDontSee('Ticket promedio');
});

test('primeras visitas con filtro de consultorio cuentan la primera cita en la clínica', function () {
    $room = Room::query()->create(['clinic_id' => $this->admin->clinic_id, 'name' => 'Sillón 2', 'short_code' => 'S2', 'color' => '#0E7C7B']);
    $veteran = Patient::factory()->create();
    $newbie = Patient::factory()->create();

    reportAppointment($veteran, $this->dentist, '2026-10-01 09:00', AppointmentStatus::Completed); // otro consultorio, antes
    reportAppointment($veteran, $this->dentist, '2026-11-10 09:00', AppointmentStatus::Completed, ['room_id' => $room->id]);
    reportAppointment($newbie, $this->dentist, '2026-11-11 09:00', AppointmentStatus::Completed, ['room_id' => $room->id]);

    $data = app(SchedulingReport::class)->filter(null, $room->id)->firstVisits($this->range);

    expect($data['new_patients'])->toBe(1)->and($data['total_appointments'])->toBe(2);
});

test('atajos de rango ponen el mes anterior completo', function () {
    $prev = ClinicClock::today()->subMonthNoOverflow();

    Volt::test('pages.reports.index')
        ->call('preset', 'mes-anterior')
        ->assertSet('from', $prev->startOfMonth()->toDateString())
        ->assertSet('to', $prev->endOfMonth()->toDateString());
});

test('sin el permiso de la familia la pestaña no se muestra ni se exporta', function () {
    $user = User::factory()->create();
    $user->givePermissionTo('reports.view');
    $this->actingAs($user);

    expect(ReportSections::visibleTo($user))->toBe(['resumen' => 'Resumen']);

    Volt::test('pages.reports.index', ['section' => 'cobros'])
        ->call('showSection', 'cobros')
        ->assertSet('section', 'resumen')
        ->assertDontSee('Ticket promedio');

    $this->get(route('reports.export', ['desde' => '2026-11-01', 'hasta' => '2026-11-30', 'seccion' => 'cobros']))->assertForbidden();

    $user->givePermissionTo('reports.billing.read');
    $this->get(route('reports.export', ['desde' => '2026-11-01', 'hasta' => '2026-11-30', 'seccion' => 'cobros']))->assertOk();
});

test('exportar CSV por sección: cabecera, BOM, filas y protección de fórmulas', function () {
    $patient = Patient::factory()->create();
    $tricky = User::factory()->create(['name' => '=HYPERLINK("x")']);
    $quote = Quote::factory()->accepted('60.00')->create(['patient_id' => $patient->id, 'created_by' => $tricky->id]);
    $quote->forceFill(['created_at' => CarbonImmutable::parse('2026-11-05 12:00')->utc()])->save();
    reportPayment($patient, '25.00', PaymentMethod::Yape, '2026-11-05');

    $csv = $this->get(route('reports.export', ['desde' => '2026-11-01', 'hasta' => '2026-11-30', 'seccion' => 'cobros']))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
        ->streamedContent();

    expect($csv)->toStartWith("\xEF\xBB\xBFbloque,concepto,cantidad,monto")
        ->and($csv)->toContain('resumen,"Cobros vigentes",1,25.00')
        ->and($csv)->toContain('por_metodo,'.PaymentMethod::Yape->label().',1,25.00');

    $budgets = $this->get(route('reports.export', ['desde' => '2026-11-01', 'hasta' => '2026-11-30', 'seccion' => 'presupuestos']))->streamedContent();
    expect($budgets)->toContain('por_profesional,"\'=HYPERLINK(""x"")",1,60.00')
        ->not->toContain('por_profesional,"=HYPERLINK');

    foreach (['por-cobrar', 'agenda', 'pacientes', 'gastos'] as $section) {
        $this->get(route('reports.export', ['desde' => '2026-11-01', 'hasta' => '2026-11-30', 'seccion' => $section]))->assertOk();
    }

    $this->get(route('reports.export', ['desde' => '2026-11-01', 'hasta' => '2026-11-30', 'seccion' => 'inventada']))->assertSessionHasErrors('seccion');
});

test('sin sección el CSV de siempre no cambia', function () {
    $csv = $this->get(route('reports.export', ['desde' => '2026-11-01', 'hasta' => '2026-11-30']))->streamedContent();

    expect($csv)->toStartWith('seccion,concepto,valor')->not->toContain("\xEF\xBB\xBF");
});

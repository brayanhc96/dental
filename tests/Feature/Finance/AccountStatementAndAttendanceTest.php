<?php

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\ClinicalNoteKind;
use App\Enums\PaymentMethod;
use App\Enums\TreatmentItemStatus;
use App\Enums\TreatmentPlanStatus;
use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\ClinicalNote;
use App\Models\Patient;
use App\Models\Service;
use App\Models\TreatmentPlan;
use App\Models\TreatmentPlanItem;
use App\Models\User;
use App\Services\PaymentService;
use App\Support\ClinicClock;
use Database\Seeders\Permissions\CashPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\ServiceCatalogSeeder;
use Illuminate\Support\Facades\DB;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CashPermissionsSeeder::class);
    $this->seed(ServiceCatalogSeeder::class);

    $this->patient = Patient::factory()->create();
    $this->dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);
});

/** Plan activo con un ítem pendiente para el paciente. */
function activePlanItem(object $test): TreatmentPlanItem
{
    $plan = TreatmentPlan::query()->create([
        'patient_id' => $test->patient->id,
        'title' => 'Plan activo',
        'status' => TreatmentPlanStatus::Active,
        'created_by' => $test->dentist->id,
    ]);

    return TreatmentPlanItem::query()->create([
        'plan_id' => $plan->id,
        'service_id' => Service::query()->where('code', 'OPE-RS')->value('id'),
        'description' => 'Resina simple',
        'quantity' => 1,
        'unit_price' => '120.00',
        'discount' => '0.00',
        'status' => TreatmentItemStatus::Accepted,
        'sort_order' => 1,
    ]);
}

/** Cita «En atención» del paciente con el odontólogo de prueba. */
function inChairAppointment(object $test): Appointment
{
    $appointment = (new Appointment)->forceFill([
        'clinic_id' => 1,
        'public_code' => strtoupper(substr(md5(uniqid('', true)), 0, 8)),
        'patient_id' => $test->patient->id,
        'dentist_id' => $test->dentist->id,
        'starts_at' => now()->subHour(),
        'ends_at' => now()->subMinutes(15),
        'status' => AppointmentStatus::InChair,
        'source' => AppointmentSource::Staff,
    ]);
    $appointment->save();

    return $appointment;
}

test('el estado de cuenta muestra saldo y abonos en la pestaña Administración', function () {
    $this->actingAs($this->reception);
    app(PaymentService::class)->register([
        'patient_id' => $this->patient->id,
        'amount' => '50.00',
        'method' => PaymentMethod::Yape,
        'reference' => 'OP-200300',
        'paid_date' => ClinicClock::today()->toDateString(),
    ]);

    $this->get(route('patients.show', [$this->patient, 'tab' => 'administracion']))
        ->assertOk()
        ->assertSee('Estado de cuenta')
        ->assertSee('Saldo pendiente')
        ->assertSee('S/ 50.00');
});

test('el asistente no ve el estado de cuenta', function () {
    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);
    $this->actingAs($assistant);

    $this->get(route('patients.show', [$this->patient, 'tab' => 'administracion']))
        ->assertOk()
        ->assertDontSee('Estado de cuenta');
});

test('registrar atención crea nota de evolución cifrada, completa la cita y marca el ítem hecho', function () {
    $this->actingAs($this->dentist);
    $item = activePlanItem($this);
    $appointment = inChairAppointment($this);

    Volt::test('pages.appointments.attend', ['appointment' => $appointment])
        ->set('evolution', 'Resina colocada en 16 sin complicaciones.')
        ->set('doneItems', [$item->id])
        ->call('save')
        ->assertHasNoErrors();

    $note = ClinicalNote::query()->where('appointment_id', $appointment->id)->firstOrFail();

    expect($note->kind)->toBe(ClinicalNoteKind::Evolution)
        ->and($note->body)->toBe('Resina colocada en 16 sin complicaciones.');

    // Cifrado en reposo: el valor crudo no es el texto en claro.
    $raw = DB::table('clinical_notes')->where('id', $note->id)->value('body');
    expect($raw)->not->toContain('Resina colocada');

    expect($appointment->refresh()->status)->toBe(AppointmentStatus::Completed)
        ->and($item->refresh()->status)->toBe(TreatmentItemStatus::Done)
        ->and(DB::table('appointment_plan_items')->where('appointment_id', $appointment->id)->count())->toBe(1);
});

test('la recepción no puede abrir ni escribir la evolución', function () {
    $this->actingAs($this->reception);
    $appointment = inChairAppointment($this);

    $this->get(route('appointments.attend', $appointment))->assertForbidden();

    expect(ClinicalNote::query()->where('appointment_id', $appointment->id)->exists())->toBeFalse()
        ->and($appointment->refresh()->status)->toBe(AppointmentStatus::InChair);
});

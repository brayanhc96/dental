<?php

use App\Enums\LabOrderStatus;
use App\Enums\LabWorkType;
use App\Enums\UserRole;
use App\Models\Clinic;
use App\Models\ExternalContact;
use App\Models\LabOrder;
use App\Models\Patient;
use App\Models\User;
use App\Services\LabOrderService;
use App\Support\ClinicClock;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);
    $this->patient = Patient::factory()->create(['clinic_id' => $this->dentist->clinic_id]);
    $this->lab = ExternalContact::factory()->create(['clinic_id' => $this->dentist->clinic_id]);
});

test('odontólogo ve el listado y crea una orden', function () {
    $this->actingAs($this->dentist)
        ->get(route('lab-orders.index'))
        ->assertOk()
        ->assertSee('Órdenes de laboratorio');

    app(LabOrderService::class)->create([
        'patient_id' => $this->patient->id,
        'external_contact_id' => $this->lab->id,
        'work_type' => LabWorkType::Crown->value,
        'tooth_reference' => '1.6',
        'status' => LabOrderStatus::Sent->value,
        'sent_date' => ClinicClock::today()->toDateString(),
        'promised_date' => ClinicClock::today()->addDays(5)->toDateString(),
        'cost' => '400.00',
    ], $this->dentist);

    $this->actingAs($this->dentist)
        ->get(route('lab-orders.index'))
        ->assertSee('Corona')
        ->assertSee($this->patient->full_name);
});

test('asistente ve órdenes pero no gestiona', function () {
    LabOrder::factory()->create([
        'clinic_id' => $this->patient->clinic_id,
        'patient_id' => $this->patient->id,
        'external_contact_id' => $this->lab->id,
    ]);

    $this->actingAs($this->assistant)
        ->get(route('lab-orders.index'))
        ->assertOk()
        ->assertDontSee('Nueva orden');

    expect($this->assistant->can('lab_orders.manage'))->toBeFalse();
});

test('pestaña laboratorio en ficha del paciente', function () {
    $this->actingAs($this->dentist)
        ->get(route('patients.show', [$this->patient, 'tab' => 'laboratorio']))
        ->assertOk()
        ->assertSee('Órdenes de laboratorio');
});

test('transición a recibida guarda la fecha de recepción', function () {
    $order = LabOrder::factory()->create([
        'clinic_id' => $this->patient->clinic_id,
        'patient_id' => $this->patient->id,
        'external_contact_id' => $this->lab->id,
        'status' => LabOrderStatus::InProgress,
        'sent_date' => ClinicClock::today()->subDays(3),
    ]);

    app(LabOrderService::class)->transition($order, LabOrderStatus::Received, $this->dentist);

    expect($order->fresh()->status)->toBe(LabOrderStatus::Received)
        ->and($order->fresh()->received_date?->toDateString())->toBe(ClinicClock::today()->toDateString());
});

test('órdenes atrasadas se cuentan en el servicio', function () {
    LabOrder::factory()->create([
        'clinic_id' => $this->patient->clinic_id,
        'patient_id' => $this->patient->id,
        'external_contact_id' => $this->lab->id,
        'status' => LabOrderStatus::InProgress,
        'sent_date' => ClinicClock::today()->subDays(10),
        'promised_date' => ClinicClock::today()->subDay(),
    ]);

    expect(app(LabOrderService::class)->overdueCount((int) $this->dentist->clinic_id))->toBe(1);
});

test('PDF de orden requiere permiso de vista', function () {
    $order = LabOrder::factory()->create([
        'clinic_id' => $this->patient->clinic_id,
        'patient_id' => $this->patient->id,
        'external_contact_id' => $this->lab->id,
    ]);

    $this->actingAs($this->dentist)
        ->get(route('lab-orders.pdf', $order))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    $this->actingAs($this->assistant)
        ->get(route('lab-orders.pdf', $order))
        ->assertOk();
});

test('aislamiento por clínica en consulta directa', function () {
    $otherClinic = Clinic::query()->create(['trade_name' => 'Clínica remota']);
    $otherPatient = Patient::factory()->create(['clinic_id' => $otherClinic->id]);
    $otherLab = ExternalContact::factory()->create(['clinic_id' => $otherClinic->id]);
    $foreign = LabOrder::factory()->create([
        'clinic_id' => $otherClinic->id,
        'patient_id' => $otherPatient->id,
        'external_contact_id' => $otherLab->id,
    ]);

    $this->actingAs($this->dentist);

    expect(LabOrder::query()->whereKey($foreign->id)->exists())->toBeFalse();
});

test('directorio de laboratorios solo con manage', function () {
    $this->actingAs($this->dentist)
        ->get(route('lab-orders.contacts'))
        ->assertOk();

    $this->actingAs($this->assistant)
        ->get(route('lab-orders.contacts'))
        ->assertForbidden();
});

test('panel en ficha crea borrador vía Livewire', function () {
    $this->actingAs($this->dentist);

    Volt::test('patients.lab-orders-panel', ['patientId' => $this->patient->id])
        ->set('showForm', true)
        ->set('externalContactId', $this->lab->id)
        ->set('workType', LabWorkType::Bridge->value)
        ->set('toothReference', '2.4-2.6')
        ->call('save')
        ->assertHasNoErrors();

    expect(LabOrder::query()->where('patient_id', $this->patient->id)->count())->toBe(1);
});

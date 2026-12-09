<?php

use App\Enums\ContactType;
use App\Enums\LabOrderStatus;
use App\Enums\UserRole;
use App\Events\LabOrderStatusChanged;
use App\Models\Clinic;
use App\Models\Contact;
use App\Models\LabOrder;
use App\Models\Patient;
use App\Models\User;
use App\Services\ContactService;
use App\Services\LabOrderService;
use App\Support\ClinicClock;
use Database\Seeders\Permissions\LabOrdersPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(LabOrdersPermissionsSeeder::class);

    $this->admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->actingAs($this->admin);
    $this->orders = app(LabOrderService::class);
    $this->lab = app(ContactService::class)->create(['name' => 'Laboratorio Dental Andino', 'contact_type' => ContactType::Lab->value]);
    $this->patient = Patient::factory()->create();
});

function labOrderData(array $overrides = []): array
{
    return array_merge([
        'patient_id' => (string) test()->patient->id,
        'lab_contact_id' => (string) test()->lab->id,
        'work_type' => 'crown',
        'tooth_reference' => '1.6',
        'impression_type' => 'digital_scan',
        'antagonist_info' => '',
        'shade' => 'A2',
        'sent_date' => '2026-12-01',
        'expected_date' => '2026-12-10',
        'cost' => '180.50',
        'notes' => 'Corona zirconio',
    ], $overrides);
}

test('crear una orden la deja «enviada» con autor, clínica y costo', function () {
    $order = $this->orders->create(labOrderData());

    expect($order->status)->toBe(LabOrderStatus::Sent)
        ->and($order->clinic_id)->toBe($this->admin->clinic_id)
        ->and($order->created_by)->toBe($this->admin->id)
        ->and((string) $order->cost)->toBe('180.50')
        ->and($order->received_date)->toBeNull()
        ->and($order->antagonist_info)->toBeNull();
});

test('al crear se ignora un estado o fecha de recepción enviados', function () {
    $order = $this->orders->create(labOrderData(['status' => 'received', 'received_date' => '2026-12-02']));

    expect($order->status)->toBe(LabOrderStatus::Sent)->and($order->received_date)->toBeNull();
});

test('valida tipo de trabajo, impresión, color VITA, fechas, costo y longitudes', function () {
    try {
        $this->orders->create(labOrderData([
            'work_type' => 'inventado', 'impression_type' => 'yeso', 'shade' => 'Z9', 'sent_date' => '',
            'expected_date' => 'mañana', 'cost' => '-5', 'tooth_reference' => str_repeat('1', 51),
        ]));
        $this->fail('Debió fallar la validación');
    } catch (ValidationException $e) {
        expect(array_keys($e->errors()))->toEqualCanonicalizing(['work_type', 'impression_type', 'shade', 'sent_date', 'expected_date', 'cost', 'tooth_reference']);
    }
});

test('paciente y laboratorio deben ser de la misma clínica', function () {
    $other = Clinic::query()->create(['trade_name' => 'Otra clínica']);
    $foreignPatient = Patient::factory()->create(['clinic_id' => $other->id]);
    $foreignLab = new Contact(['name' => 'Lab ajeno', 'contact_type' => 'lab']);
    $foreignLab->clinic_id = $other->id;
    $foreignLab->save();

    expect(fn () => $this->orders->create(labOrderData(['patient_id' => (string) $foreignPatient->id])))
        ->toThrow(ValidationException::class, 'El paciente no pertenece a este consultorio.');
    expect(fn () => $this->orders->create(labOrderData(['lab_contact_id' => (string) $foreignLab->id])))
        ->toThrow(ValidationException::class, 'El laboratorio no pertenece a este consultorio.');
    expect(LabOrder::query()->withoutGlobalScopes()->count())->toBe(0);
});

test('una orden de otra clínica no es visible', function () {
    $order = $this->orders->create(labOrderData());
    $other = Clinic::query()->create(['trade_name' => 'Otra clínica']);
    $foreign = User::factory()->create(['clinic_id' => $other->id])->assignRole(UserRole::Admin->value);

    $this->actingAs($foreign);

    expect(LabOrder::query()->find($order->id))->toBeNull();
});

test('pasar a «recibida» sella la fecha de hoy en Lima una sola vez y emite el evento', function () {
    Event::fake([LabOrderStatusChanged::class]);
    $order = $this->orders->create(labOrderData());

    $order = $this->orders->changeStatus($order, 'in_progress');
    $order = $this->orders->changeStatus($order, 'received');
    $today = ClinicClock::today()->toDateString();

    expect($order->status)->toBe(LabOrderStatus::Received)
        ->and($order->received_date->toDateString())->toBe($today);

    // Repetir el estado no pisa la fecha ni emite evento.
    $order->forceFill(['received_date' => '2026-11-30'])->save();
    $order = $this->orders->changeStatus($order->fresh(), 'received');
    expect($order->received_date->toDateString())->toBe('2026-11-30');

    Event::assertDispatchedTimes(LabOrderStatusChanged::class, 2);
    Event::assertDispatched(LabOrderStatusChanged::class, fn (LabOrderStatusChanged $e) => $e->previousStatus === 'in_progress' && $e->status === 'received' && $e->toothReference === '1.6');
});

test('una fecha de recepción indicada no se reemplaza', function () {
    $order = $this->orders->create(labOrderData());
    $order = $this->orders->update($order, ['status' => 'received', 'received_date' => '2026-12-05']);

    expect($order->received_date->toDateString())->toBe('2026-12-05');
});

test('el estado se cambia libremente, también desde cancelada (como la referencia)', function () {
    $order = $this->orders->create(labOrderData());

    $order = $this->orders->changeStatus($order, 'cancelled');
    expect($order->status)->toBe(LabOrderStatus::Cancelled);

    $order = $this->orders->changeStatus($order, 'ready');
    expect($order->status)->toBe(LabOrderStatus::Ready);

    expect(fn () => $this->orders->changeStatus($order, 'perdida'))->toThrow(ValidationException::class);
});

test('editar no cambia paciente ni fecha de envío', function () {
    $order = $this->orders->create(labOrderData());
    $otherPatient = Patient::factory()->create();

    $order = $this->orders->update($order, ['patient_id' => $otherPatient->id, 'sent_date' => '2026-01-01', 'work_type' => 'bridge', 'cost' => '']);

    expect($order->patient_id)->toBe($this->patient->id)
        ->and($order->sent_date->toDateString())->toBe('2026-12-01')
        ->and($order->work_type->value)->toBe('bridge')
        ->and($order->cost)->toBeNull();
});

test('atrasada: pendiente con fecha prevista pasada; recibida o cancelada no cuentan', function () {
    $yesterday = ClinicClock::today()->subDay()->toDateString();
    $late = $this->orders->create(labOrderData(['expected_date' => $yesterday]));
    $done = $this->orders->changeStatus($this->orders->create(labOrderData(['expected_date' => $yesterday])), 'received');

    expect($late->isOverdue())->toBeTrue()->and($done->isOverdue())->toBeFalse();
});

test('el contacto se desactiva en vez de borrarse y valida sus datos', function () {
    $contacts = app(ContactService::class);
    $contacts->setActive($this->lab, false);

    expect($this->lab->fresh()->is_active)->toBeFalse()
        ->and(Contact::query()->active()->count())->toBe(0);

    expect(fn () => $contacts->create(['name' => '', 'contact_type' => 'amigo', 'email' => 'no-es-correo']))
        ->toThrow(ValidationException::class);
});

test('permisos por rol como DentalPin', function () {
    $dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $receptionist = User::factory()->create()->assignRole(UserRole::Receptionist->value);
    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);

    foreach ([$dentist, $receptionist, $assistant] as $user) {
        expect($user->can('lab_orders.view'))->toBeTrue()->and($user->can('lab_orders.manage'))->toBeTrue()->and($user->can('contacts.view'))->toBeTrue();
    }

    expect($dentist->can('contacts.manage'))->toBeFalse()
        ->and($receptionist->can('contacts.manage'))->toBeTrue()
        ->and($assistant->can('contacts.manage'))->toBeTrue();
});

test('sin permiso no entra a las pantallas', function () {
    $nobody = User::factory()->create();

    $this->actingAs($nobody)->get(route('lab-orders.index'))->assertForbidden();
    $this->actingAs($nobody)->get(route('contacts.index'))->assertForbidden();
});

test('las pantallas cargan y el menú enlaza laboratorio', function () {
    $this->orders->create(labOrderData());

    $this->get(route('lab-orders.index'))->assertOk()->assertSee('Laboratorio Dental Andino')->assertSee('Corona')->assertSee('S/ 180.50');
    $this->get(route('contacts.index'))->assertOk()->assertSee('Laboratorio Dental Andino');
    $this->get(route('dashboard'))->assertOk()->assertSee('href="'.route('lab-orders.index').'"', false);
});

test('pantalla: registrar una orden eligiendo paciente y cambiar su estado', function () {
    $component = Volt::test('pages.lab-orders.index')
        ->call('openCreate')
        ->call('pickPatient', $this->patient->id)
        ->set('form.work_type', 'veneer')
        ->set('form.tooth_reference', '2.1')
        ->set('form.cost', '90')
        ->call('save')
        ->assertHasNoErrors();

    $order = LabOrder::query()->sole();
    expect($order->work_type->value)->toBe('veneer')
        ->and($order->lab_contact_id)->toBe($this->lab->id)
        ->and($order->sent_date->toDateString())->toBe(ClinicClock::today()->toDateString());

    $component->call('setStatus', $order->id, 'ready');
    expect($order->fresh()->status)->toBe(LabOrderStatus::Ready);
});

test('pantalla: filtros por paciente, laboratorio y estado con totales', function () {
    $otherPatient = Patient::factory()->create();
    $otherLab = app(ContactService::class)->create(['name' => 'Lab Sur', 'contact_type' => 'lab']);
    $this->orders->create(labOrderData(['cost' => '100']));
    $this->orders->create(labOrderData(['patient_id' => (string) $otherPatient->id, 'lab_contact_id' => (string) $otherLab->id, 'cost' => '40']));
    $cancelled = $this->orders->changeStatus($this->orders->create(labOrderData(['cost' => '999'])), 'cancelled');

    Volt::test('pages.lab-orders.index', [])
        ->set('patientId', $this->patient->id)
        ->assertViewHas('totalCount', 2)
        ->assertViewHas('costTotal', 'S/ 100.00')
        ->set('status', 'cancelled')
        ->assertViewHas('orders', fn ($p) => $p->total() === 1 && $p->first()->id === $cancelled->id)
        ->set('patientId', null)->set('status', '')
        ->set('labId', (string) $otherLab->id)
        ->assertViewHas('orders', fn ($p) => $p->total() === 1);
});

test('pantalla: el odontólogo ve el directorio pero no puede editarlo', function () {
    $dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->actingAs($dentist);

    Volt::test('pages.lab-orders.contacts')->assertViewHas('canManage', false)->call('openCreate')->assertForbidden();
});

test('la ficha del paciente enlaza a sus órdenes de laboratorio', function () {
    $this->get(route('patients.show', $this->patient))
        ->assertOk()
        ->assertSee('href="'.route('lab-orders.index', ['paciente' => $this->patient->id]).'"', false);

    $this->orders->create(labOrderData());
    $other = Patient::factory()->create();
    $this->orders->create(labOrderData(['patient_id' => (string) $other->id]));

    $this->get(route('lab-orders.index', ['paciente' => $this->patient->id]))
        ->assertOk()
        ->assertSee('data-testid="filtro-paciente"', false)
        ->assertSee(e($this->patient->full_name), false)
        ->assertDontSee(e($other->full_name), false);
});

test('pantalla: editar una orden cambia trabajo, costo y prevista sin tocar paciente ni envío', function () {
    $order = $this->orders->create(labOrderData());

    Volt::test('pages.lab-orders.index')
        ->call('startEdit', $order->id)
        ->assertSet('form.patient_id', (string) $this->patient->id)
        ->set('form.work_type', 'bridge')
        ->set('form.cost', '250')
        ->set('form.expected_date', '2026-12-20')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('showForm', false);

    $order->refresh();
    expect($order->work_type->value)->toBe('bridge')
        ->and((string) $order->cost)->toBe('250.00')
        ->and($order->expected_date->toDateString())->toBe('2026-12-20')
        ->and($order->patient_id)->toBe($this->patient->id)
        ->and($order->sent_date->toDateString())->toBe('2026-12-01');
});

test('pantalla: directorio crea, busca en notas, desactiva y muestra inactivos', function () {
    $component = Volt::test('pages.lab-orders.contacts')
        ->call('openCreate')
        ->set('form.name', 'Lab Norte')
        ->set('form.contact_type', 'lab')
        ->set('form.notes', 'Especialista en zirconio')
        ->call('save')
        ->assertHasNoErrors();

    $lab = Contact::query()->where('name', 'Lab Norte')->sole();

    $component->set('search', 'zirconio')
        ->assertViewHas('contacts', fn ($p) => $p->total() === 1 && $p->first()->id === $lab->id)
        ->call('toggleActive', $lab->id)
        ->assertViewHas('contacts', fn ($p) => $p->total() === 0)
        ->set('includeInactive', true)
        ->assertViewHas('contacts', fn ($p) => $p->total() === 1);

    expect($lab->fresh()->is_active)->toBeFalse();
});

<?php

use App\Enums\UserRole;
use App\Models\Clinic;
use App\Models\MessageTemplate;
use App\Models\Patient;
use App\Models\User;
use App\Services\MessageRenderer;
use App\Support\ClinicClock;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);
    $this->dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
});

/** Paciente con vencimiento de control hoy (última visita hace 6 meses). */
function notifDuePatient(array $attributes = []): Patient
{
    $due = ClinicClock::today();

    return Patient::factory()->create(array_merge([
        'first_names' => 'Rosa',
        'paternal_surname' => 'Vildoso',
        'phone_e164' => '+51987654321',
        'last_visit_on' => $due->subMonthsNoOverflow(6)->toDateString(),
    ], $attributes));
}

test('el renderer reemplaza variables y detecta las desconocidas', function () {
    $renderer = app(MessageRenderer::class);

    expect($renderer->render('Hola {paciente}, cita en {clinica}.', ['paciente' => 'Ana', 'clinica' => 'Dental Sur']))
        ->toBe('Hola Ana, cita en Dental Sur.')
        ->and($renderer->unknownVariables('Hola {nombre} y {paciente}'))->toBe(['{nombre}']);
});

test('las predeterminadas se crean una sola vez por clínica', function () {
    $renderer = app(MessageRenderer::class);

    $renderer->ensureDefaults();
    $renderer->ensureDefaults();

    expect(MessageTemplate::query()->count())->toBe(count(MessageRenderer::DEFAULTS));
});

test('solo quien administra la configuración abre la pantalla de mensajes', function () {
    $this->actingAs($this->admin)->get(route('settings.messages.index'))->assertOk();
    $this->actingAs($this->reception)->get(route('settings.messages.index'))->assertForbidden();
    $this->actingAs($this->dentist)->get(route('settings.messages.index'))->assertForbidden();
});

test('el administrador crea una plantilla con variables válidas', function () {
    $this->actingAs($this->admin);

    Volt::test('pages.settings.messages.index')
        ->set('key', 'recordatorio_limpieza')
        ->set('name', 'Limpieza')
        ->set('category', 'recordatorio')
        ->set('body', 'Hola {paciente}, su cita es el {cuando}.')
        ->call('save')
        ->assertHasNoErrors();

    expect(MessageTemplate::query()->where('key', 'recordatorio_limpieza')->where('is_active', true)->exists())->toBeTrue();
});

test('rechaza variables que no existen en el texto', function () {
    $this->actingAs($this->admin);

    Volt::test('pages.settings.messages.index')
        ->set('key', 'prueba_variable')
        ->set('name', 'Prueba')
        ->set('category', 'cobro')
        ->set('body', 'Hola {nombre}, pague aquí por favor.')
        ->call('save')
        ->assertHasErrors(['body']);

    expect(MessageTemplate::query()->where('key', 'prueba_variable')->exists())->toBeFalse();
});

test('las plantillas de otra clínica no aparecen', function () {
    $other = Clinic::query()->create(['trade_name' => 'Remota Mensajes']);
    (new MessageTemplate)->forceFill([
        'clinic_id' => $other->id,
        'key' => 'ajena_mensaje',
        'name' => 'PlantillaAjenaSecreta',
        'category' => 'cobro',
        'body' => 'Mensaje de otra clínica.',
        'is_active' => true,
    ])->save();

    $this->actingAs($this->admin)
        ->get(route('settings.messages.index'))
        ->assertOk()
        ->assertDontSee('PlantillaAjenaSecreta');
});

test('una plantilla desactivada no genera enlace de WhatsApp en seguimiento', function () {
    app(MessageRenderer::class)->ensureDefaults();
    MessageTemplate::query()->where('key', 'recall_notice_1')->update(['is_active' => false]);
    notifDuePatient();

    $this->actingAs($this->reception)
        ->get(route('recalls.index'))
        ->assertOk()
        ->assertSee('Plantilla desactivada en Mensajes')
        ->assertDontSee('wa.me/51987654321', false);
});

test('el seguimiento usa el texto de la plantilla de la clínica', function () {
    app(MessageRenderer::class)->ensureDefaults();
    MessageTemplate::query()->where('key', 'recall_notice_1')->update([
        'body' => 'Buenas {paciente}, control en {clinica} pronto.',
    ]);
    notifDuePatient(['first_names' => 'Lucia']);

    $this->actingAs($this->reception)
        ->get(route('recalls.index'))
        ->assertOk()
        ->assertSee('wa.me/51987654321', false)
        ->assertSee('Buenas%20Lucia', false);
});

test('el badge de Seguimiento cuenta los pacientes por contactar', function () {
    notifDuePatient();

    $this->actingAs($this->reception)
        ->get(route('recalls.index'))
        ->assertSee('1 pacientes por contactar', false);

    $this->actingAs($this->dentist)
        ->get(route('dashboard'))
        ->assertDontSee('pacientes por contactar', false);
});

<?php

use App\Enums\LeadStatus;
use App\Enums\PatientStatus;
use App\Enums\RecallPriority;
use App\Enums\RecallReason;
use App\Enums\RecallStatus;
use App\Enums\UserRole;
use App\Models\Clinic;
use App\Models\Lead;
use App\Models\LeadIntakeKey;
use App\Models\LeadSettings;
use App\Models\Patient;
use App\Models\Recall;
use App\Models\User;
use App\Services\ActivityJournalService;
use App\Services\Leads\LeadIntakeService;
use App\Services\Leads\LeadMatching;
use App\Services\Leads\LeadService;
use App\Services\Leads\LeadSettingsService;
use App\Support\ClinicContext;
use Carbon\Carbon;
use Database\Seeders\Permissions\LeadsPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(LeadsPermissionsSeeder::class);
    Carbon::setTestNow(Carbon::parse('2026-12-04 10:00:00', 'America/Lima'));
    $this->admin = User::query()->where('email', 'admin@consultorio.test')->firstOrFail();
    $this->key = app(LeadSettingsService::class)->rotateKey(1)['plaintext'];
});

afterEach(function () {
    Carbon::setTestNow();
    ClinicContext::clear();
});

function leadBody(array $overrides = []): array
{
    return array_merge([
        'full_name' => 'Rosa Quispe Mamani',
        'phone' => '987 111 222',
        'email' => 'rosa@example.com',
        'motive' => 'Dolor de muela',
        'description' => 'Me duele desde ayer.',
        'availability_days' => ['wed', 'mon', 'mon'],
        'availability_slot' => 'morning',
        'website' => '',
    ], $overrides);
}

function postLead(string $key, array $body)
{
    return test()->withHeaders(['X-Lead-Key' => $key])->postJson('/api/public/v1/leads/intake', $body);
}

function leadPatient(array $attrs = []): Patient
{
    return ClinicContext::run((int) ($attrs['clinic_id'] ?? 1), fn () => Patient::factory()->create($attrs));
}

// --- Regla de enrutado ------------------------------------------------------

test('una persona nueva crea un prospecto «nuevo» con días canónicos y responde 201 genérico', function () {
    $response = postLead($this->key, leadBody())->assertCreated();

    expect($response->json())->toBe(['data' => ['received' => true]]);
    $lead = Lead::query()->withoutGlobalScopes()->sole();
    expect($lead->clinic_id)->toBe(1)
        ->and($lead->status)->toBe(LeadStatus::New)
        ->and($lead->availability_days)->toBe(['mon', 'wed'])
        ->and($lead->availability_slot)->toBe('morning');
});

test('si el teléfono (últimos 9 dígitos) ya es de un paciente, no hay prospecto: va a Seguimiento para llamar hoy', function () {
    $patient = leadPatient(['phone_e164' => '+51987111222']);

    $body = postLead($this->key, leadBody(['phone' => '+51 987-111-222', 'email' => null]))->assertCreated()->json();

    expect($body)->toBe(['data' => ['received' => true]])
        ->and(Lead::query()->withoutGlobalScopes()->count())->toBe(0);

    $recall = Recall::query()->withoutGlobalScopes()->sole();
    expect($recall->patient_id)->toBe($patient->id)
        ->and($recall->reason)->toBe(RecallReason::Other)
        ->and($recall->priority)->toBe(RecallPriority::High)
        ->and($recall->status)->toBe(RecallStatus::Pending)
        ->and($recall->due_date->toDateString())->toBe('2026-12-04')
        ->and($recall->reason_note)->toStartWith('Formulario web — enviado como: Rosa Quispe Mamani · +51 987-111-222')
        ->and($recall->reason_note)->toContain('Dolor de muela')
        ->and($recall->reason_note)->not->toContain('morning');
});

test('coincide por correo sin distinguir mayúsculas', function () {
    leadPatient(['email' => 'Rosa@Example.com', 'phone_e164' => '+51911000000']);

    postLead($this->key, leadBody(['phone' => '955000000']))->assertCreated();

    expect(Lead::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(Recall::query()->withoutGlobalScopes()->count())->toBe(1);
});

test('un paciente archivado no cuenta: su consulta crea prospecto', function () {
    leadPatient(['phone_e164' => '+51987111222', 'status' => PatientStatus::Archived]);

    postLead($this->key, leadBody())->assertCreated();

    expect(Lead::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and(Recall::query()->withoutGlobalScopes()->count())->toBe(0);
});

test('paciente que no quiere contacto: el seguimiento queda «a revisar» y la respuesta es la misma', function () {
    leadPatient(['phone_e164' => '+51987111222', 'do_not_contact' => true]);

    expect(postLead($this->key, leadBody())->assertCreated()->json())->toBe(['data' => ['received' => true]])
        ->and(Recall::query()->withoutGlobalScopes()->sole()->status)->toBe(RecallStatus::NeedsReview);
});

test('una consulta repetida actualiza el mismo seguimiento y añade la nota sin duplicarla ni sobrescribir', function () {
    leadPatient(['phone_e164' => '+51987111222']);

    postLead($this->key, leadBody())->assertCreated();
    postLead($this->key, leadBody())->assertCreated(); // mismo bloque: no se repite
    postLead($this->key, leadBody(['motive' => 'Quiero blanqueamiento', 'description' => null]))->assertCreated();

    $recall = Recall::query()->withoutGlobalScopes()->sole();
    expect(substr_count($recall->reason_note, 'Dolor de muela'))->toBe(1)
        ->and($recall->reason_note)->toContain("\n\n---\n\n")
        ->and($recall->reason_note)->toEndWith('Quiero blanqueamiento');
});

test('la nota respeta el tope de 4000 caracteres y no sobrescribe lo que escribió el personal', function () {
    expect(LeadIntakeService::mergedNote(null, 'nuevo'))->toBe('nuevo')
        ->and(LeadIntakeService::mergedNote('del personal', 'nuevo'))->toBe("del personal\n\n---\n\nnuevo")
        ->and(LeadIntakeService::mergedNote(str_repeat('x', 3995), 'nuevo'))->toBe(str_repeat('x', 3995))
        ->and(mb_strlen(LeadIntakeService::composeNote(leadBody(['description' => str_repeat('y', 4000)]))))->toBe(4000)
        ->and(LeadIntakeService::composeNote(leadBody()))->toStartWith('Formulario web — enviado como:');
});

test('la clave del teléfono son los últimos 9 dígitos', function () {
    expect(LeadMatching::phoneKey('+51 987 111 222'))->toBe('987111222')
        ->and(LeadMatching::phoneKey('987-111-222'))->toBe('987111222')
        ->and(LeadMatching::phoneKey('12 34'))->toBe('1234')
        ->and(LeadMatching::phoneKey(null))->toBe('');
});

// --- Seguridad de la entrada pública ----------------------------------------

test('clave ausente, desconocida o desactivada: el mismo 401', function () {
    $missing = $this->postJson('/api/public/v1/leads/intake', leadBody())->assertUnauthorized()->json();
    $unknown = postLead('lk_inventada', leadBody())->assertUnauthorized()->json();
    app(LeadSettingsService::class)->setKeyActive(1, false);
    $inactive = postLead($this->key, leadBody())->assertUnauthorized()->json();

    expect($missing)->toBe($unknown)->toBe($inactive)
        ->and(Lead::query()->withoutGlobalScopes()->count())->toBe(0);
});

test('honeypot lleno: 201 igual y no se guarda nada', function () {
    expect(postLead($this->key, leadBody(['website' => 'http://spam.test']))->assertCreated()->json())->toBe(['data' => ['received' => true]])
        ->and(Lead::query()->withoutGlobalScopes()->count())->toBe(0);
});

test('campos desconocidos o disponibilidad en texto libre: 422 que nombra el campo', function () {
    postLead($this->key, [...leadBody(), 'availability' => 'por las tardes'])->assertStatus(422)->assertJsonValidationErrors('availability');
    postLead($this->key, leadBody(['availability_days' => ['lunes']]))->assertStatus(422)->assertJsonValidationErrors('availability_days.0');
    postLead($this->key, leadBody(['full_name' => '']))->assertStatus(422)->assertJsonValidationErrors('full_name');
});

test('límite diario: el intento bloqueado devuelve 429 y queda contado', function () {
    app(LeadSettingsService::class)->updateCap(1, 1);

    postLead($this->key, leadBody())->assertCreated();
    postLead($this->key, leadBody(['phone' => '955222333', 'email' => null]))->assertStatus(429)->assertHeader('Retry-After', '3600');

    expect(Lead::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and(LeadSettings::query()->find(1)->day_count)->toBe(2);

    // Rotar la clave no reinicia el contador.
    app(LeadSettingsService::class)->rotateKey(1);
    expect(LeadSettings::query()->find(1)->day_count)->toBe(2);
});

test('el contador se reinicia al cambiar el día (hora Lima)', function () {
    postLead($this->key, leadBody())->assertCreated();
    Carbon::setTestNow(Carbon::parse('2026-12-05 00:30:00', 'America/Lima'));
    postLead($this->key, leadBody(['phone' => '955222333', 'email' => null]))->assertCreated();

    $row = LeadSettings::query()->find(1);
    expect($row->day_count)->toBe(1)->and($row->day_count_date->toDateString())->toBe('2026-12-05');
});

test('la clave se guarda solo como hash; rotar invalida la anterior', function () {
    $stored = LeadIntakeKey::query()->where('clinic_id', 1)->sole();
    expect($stored->key_hash)->toBe(hash('sha256', $this->key))
        ->and($stored->key_hash)->not->toBe($this->key)
        ->and($stored->key_prefix)->toBe(substr($this->key, 0, 12))
        ->and($this->key)->toStartWith('lk_');

    $new = app(LeadSettingsService::class)->rotateKey(1)['plaintext'];
    postLead($this->key, leadBody())->assertUnauthorized();
    postLead($new, leadBody())->assertCreated();
    expect(LeadIntakeKey::query()->where('clinic_id', 1)->count())->toBe(1)
        ->and(LeadIntakeKey::query()->sole()->last_used_at)->not->toBeNull();
});

test('la clínica sale de la clave: una clave de la clínica 2 crea el prospecto en la clínica 2', function () {
    $other = Clinic::query()->create(['trade_name' => 'Otra', 'portal_channels' => '[]']);
    $key2 = app(LeadSettingsService::class)->rotateKey($other->id)['plaintext'];
    leadPatient(['phone_e164' => '+51987111222']); // paciente de la clínica 1: no debe coincidir

    postLead($key2, leadBody())->assertCreated();

    expect(Lead::query()->withoutGlobalScopes()->sole()->clinic_id)->toBe($other->id)
        ->and(Recall::query()->withoutGlobalScopes()->count())->toBe(0);
});

test('la entrada pública va por el grupo api (sin sesión ni CSRF) y con límite propio', function () {
    $middleware = app('router')->getRoutes()->getByName('leads.public.intake')->gatherMiddleware();

    expect($middleware)->toContain('api')->toContain('throttle:leads-intake')->not->toContain('web');
});

// --- Pantallas y permisos ---------------------------------------------------

test('alta manual: si ya es paciente avisa y va a Seguimiento; si no, crea la solicitud', function () {
    $this->actingAs($this->admin);
    leadPatient(['phone_e164' => '+51987111222', 'first_names' => 'Ana', 'paternal_surname' => 'Torres']);

    Volt::test('pages.leads.index')
        ->call('openCreate')
        ->set('full_name', 'Ana Torres')->set('phone', '987111222')->set('motive', 'Control')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('ya es paciente');
    expect(Lead::query()->count())->toBe(0)
        ->and(Recall::query()->sole()->recommended_by)->toBe($this->admin->id);

    Volt::test('pages.leads.index')
        ->call('openCreate')
        ->set('full_name', 'Luis Nuevo')->set('phone', '944555666')->set('motive', 'Ortodoncia')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Luis Nuevo');
    expect(Lead::query()->sole()->status)->toBe(LeadStatus::New);
});

test('convertir crea el paciente con la acción de siempre y marca la solicitud; no se convierte dos veces', function () {
    $this->actingAs($this->admin);
    postLead($this->key, leadBody(['phone' => '987111222']))->assertCreated();
    $lead = Lead::query()->sole();

    Volt::test('pages.leads.index')
        ->call('openConvert', $lead->id)
        ->assertSet('first_names', 'Rosa')
        ->assertSet('paternal_surname', 'Quispe Mamani')
        ->assertSet('phone_e164', '+51987111222')
        ->set('document_number', '45678912')
        ->set('data_consent', true)
        ->call('convert')
        ->assertHasNoErrors();

    $lead->refresh();
    $patient = Patient::query()->findOrFail($lead->patient_id);
    expect($lead->status)->toBe(LeadStatus::Converted)
        ->and($lead->converted_at)->not->toBeNull()
        ->and($patient->status)->toBe(PatientStatus::Prospect) // sin fecha de nacimiento
        ->and($patient->clinical_record_number)->toStartWith('HC-');

    expect(fn () => app(LeadService::class)->convert($lead, ['document_type' => 'none', 'first_names' => 'X', 'paternal_surname' => 'Y'], $this->admin))
        ->toThrow(ValidationException::class);
});

test('editar no permite marcar «convertido» a mano; contactado y descartado sí', function () {
    $this->actingAs($this->admin);
    postLead($this->key, leadBody())->assertCreated();
    $lead = Lead::query()->sole();

    Volt::test('pages.leads.index')->call('setStatus', $lead->id, 'contacted');
    expect($lead->fresh()->status)->toBe(LeadStatus::Contacted);

    Volt::test('pages.leads.index')->call('openEdit', $lead->id)->set('lead_status', 'converted')->call('save')->assertHasErrors('status');
    Volt::test('pages.leads.index')->call('setStatus', $lead->id, 'discarded');
    expect($lead->fresh()->status)->toBe(LeadStatus::Discarded);
});

test('lista: filtra por estado y busca por nombre, teléfono o correo; descartados visibles por defecto', function () {
    $this->actingAs($this->admin);
    postLead($this->key, leadBody())->assertCreated();
    postLead($this->key, leadBody(['full_name' => 'Pedro Huamán', 'phone' => '966777888', 'email' => 'pedro@example.com']))->assertCreated();
    Lead::query()->where('full_name', 'Pedro Huamán')->first()->forceFill(['status' => LeadStatus::Discarded])->save();

    $svc = app(LeadService::class);
    expect($svc->list()->total())->toBe(2)
        ->and($svc->list('discarded')->total())->toBe(1)
        ->and($svc->list(null, '966777')->total())->toBe(1)
        ->and($svc->list(null, 'rosa@')->total())->toBe(1);
});

test('permisos: odontólogo solo lee; asistente escribe pero no convierte; configuración solo admin', function () {
    $dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);
    $reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);
    postLead($this->key, leadBody())->assertCreated();
    $lead = Lead::query()->withoutGlobalScopes()->sole();

    $this->actingAs($dentist)->get(route('leads.index'))->assertOk()->assertSee('Rosa Quispe Mamani');
    Volt::actingAs($dentist)->test('pages.leads.index')->call('openCreate')->assertForbidden();

    Volt::actingAs($assistant)->test('pages.leads.index')->call('setStatus', $lead->id, 'contacted')->assertOk();
    Volt::actingAs($assistant)->test('pages.leads.index')->call('openConvert', $lead->id)->assertForbidden();

    foreach ([$dentist, $assistant, $reception] as $user) {
        $this->actingAs($user)->get(route('settings.leads.index'))->assertForbidden();
    }
    $this->actingAs($this->admin)->get(route('settings.leads.index'))->assertOk()->assertSee('Formulario web');
});

test('configuración: rotar muestra la clave una sola vez; el medidor y el límite se guardan', function () {
    $this->actingAs($this->admin);

    $component = Volt::test('pages.settings.leads.index')->call('rotate');
    $plain = $component->get('newKey');
    expect($plain)->toStartWith('lk_');
    $component->assertSee($plain)->call('forgetKey')->assertDontSee($plain);

    Volt::test('pages.settings.leads.index')->set('daily_cap', '6000')->call('saveCap')->assertHasErrors('daily_cap');
    Volt::test('pages.settings.leads.index')->set('daily_cap', '0')->call('saveCap')->assertHasNoErrors()->assertSee('(sin límite)');
    expect(LeadSettings::query()->find(1)->daily_cap)->toBe(0);
});

test('un prospecto convertido no se puede reabrir ni convertir otra vez (sin pacientes duplicados)', function () {
    $this->actingAs($this->admin);
    postLead($this->key, leadBody())->assertCreated();
    $lead = Lead::query()->sole();
    app(LeadService::class)->convert($lead, ['document_type' => 'none', 'first_names' => 'Rosa', 'paternal_surname' => 'Quispe'], $this->admin);

    Volt::test('pages.leads.index')->call('setStatus', $lead->id, 'new')->assertHasErrors('status');
    expect($lead->fresh()->status)->toBe(LeadStatus::Converted);

    // Aunque alguien forzara el estado en la BD, el enlace al paciente impide convertir de nuevo.
    Lead::query()->whereKey($lead->id)->update(['status' => 'new']);
    expect(fn () => app(LeadService::class)->convert($lead->fresh(), ['document_type' => 'none', 'first_names' => 'Rosa', 'paternal_surname' => 'Quispe'], $this->admin))
        ->toThrow(ValidationException::class)
        ->and(Patient::query()->where('first_names', 'Rosa')->where('paternal_surname', 'Quispe')->count())->toBe(1);
});

test('paciente que no quiere contacto: consultas repetidas reutilizan el mismo seguimiento «a revisar»', function () {
    leadPatient(['phone_e164' => '+51987111222', 'do_not_contact' => true]);

    postLead($this->key, leadBody())->assertCreated();
    postLead($this->key, leadBody(['motive' => 'Segunda consulta', 'description' => null]))->assertCreated();

    $recall = Recall::query()->withoutGlobalScopes()->sole();
    expect($recall->status)->toBe(RecallStatus::NeedsReview)
        ->and($recall->reason_note)->toContain('Dolor de muela')->toContain('Segunda consulta');
});

test('paciente contactable con un «Otro» antiguo a revisar: igual recibe un seguimiento pendiente para hoy', function () {
    $patient = leadPatient(['phone_e164' => '+51987111222']);
    $old = Recall::query()->withoutGlobalScopes()->create([
        'clinic_id' => 1, 'patient_id' => $patient->id, 'due_month' => '2026-06-01', 'reason' => RecallReason::Other,
        'priority' => RecallPriority::Normal, 'status' => RecallStatus::NeedsReview, 'reason_note' => 'nota antigua',
    ]);

    postLead($this->key, leadBody())->assertCreated();

    $pending = Recall::query()->withoutGlobalScopes()->where('status', RecallStatus::Pending->value)->sole();
    expect($pending->id)->not->toBe($old->id)
        ->and($pending->priority)->toBe(RecallPriority::High)
        ->and($pending->due_date->toDateString())->toBe('2026-12-04')
        ->and($old->fresh()->reason_note)->toBe('nota antigua');
});

test('la guarda del diario detecta que su tabla existe (en la BD sin migrar devuelve false y no escribe)', function () {
    expect(ActivityJournalService::ready())->toBeTrue();
});

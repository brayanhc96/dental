<?php

/*
 * Protección de datos (Ley 29733 / ARCO), réplica DentalPin `gdpr`. Cubre lo mismo que los tests de la
 * referencia (plazo, transición, consentimientos append-only, supresión parcial y retención, incidentes,
 * exportación, aislamiento por clínica) más permisos por rol y la pantalla.
 */

use App\Enums\ArcoRequestStatus;
use App\Enums\DataBreachStatus;
use App\Enums\DocumentKind;
use App\Enums\UserRole;
use App\Models\ArcoErasureLog;
use App\Models\ArcoRequest;
use App\Models\AuditLog;
use App\Models\Clinic;
use App\Models\DataBreach;
use App\Models\DocumentTemplate;
use App\Models\Patient;
use App\Models\PrivacyConsent;
use App\Models\RetentionPolicy;
use App\Models\User;
use App\Services\DataProtectionService;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Database\Seeders\Permissions\DataProtectionPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(DataProtectionPermissionsSeeder::class);

    $this->admin = User::factory()->create(['name' => 'Admin Datos'])->assignRole(UserRole::Admin->value);
    $this->actingAs($this->admin);
    $this->dp = app(DataProtectionService::class);
    $this->patient = Patient::factory()->create(['email' => 'titular@correo.test', 'billing_email' => 'factura@correo.test']);
});

function dpRequest(array $data = []): ArcoRequest
{
    return app(DataProtectionService::class)->createRequest($data + [
        'patient_id' => test()->patient->id,
        'requester_name' => 'Ana Titular',
        'requester_email' => 'ana@correo.test',
        'request_type' => 'access',
    ], auth()->id());
}

function dpPolicy(string $category, int $years = 0, ?string $holdUntil = null): RetentionPolicy
{
    return app(DataProtectionService::class)->createPolicy(['data_category' => $category, 'retention_years' => $years, 'legal_hold_until' => $holdUntil]);
}

// ── Solicitudes ARCO ─────────────────────────────────────────────────

test('una solicitud nace recibida con plazo de 30 días y queda auditada', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-04 15:00:00', 'UTC'));

    $req = dpRequest(['request_type' => 'objection', 'notes' => 'Pide dejar de recibir publicidad']);

    expect($req->status)->toBe(ArcoRequestStatus::Received)
        ->and($req->received_at->toDateTimeString())->toBe('2026-12-04 15:00:00')
        ->and($req->deadline_at->toDateTimeString())->toBe('2027-01-03 15:00:00')
        ->and($req->resolved_at)->toBeNull()
        ->and($req->clinic_id)->toBe($this->admin->clinic_id)
        ->and($req->fresh()->notes)->toBe('Pide dejar de recibir publicidad')
        ->and(DB::table('arco_requests')->value('notes'))->not->toBe('Pide dejar de recibir publicidad');

    $log = AuditLog::query()->where('action', 'gdpr.request.created')->sole();
    expect($log->new_values)->toMatchArray(['request_type' => 'objection', 'patient_id' => $this->patient->id]);
});

test('valida correo, tipo y que el paciente sea de la clínica', function () {
    $other = Clinic::query()->create(['trade_name' => 'Otra clínica']);
    $foreign = Patient::factory()->create(['clinic_id' => $other->id]);

    expect(fn () => dpRequest(['requester_email' => 'no-es-correo']))->toThrow(ValidationException::class)
        ->and(fn () => dpRequest(['request_type' => 'olvido']))->toThrow(ValidationException::class)
        ->and(fn () => dpRequest(['patient_id' => $foreign->id]))->toThrow(ValidationException::class);

    // Puede llegar sin paciente vinculado (p. ej. un prospecto).
    expect(dpRequest(['patient_id' => null])->patient_id)->toBeNull();
});

test('atendida o rechazada sella la resolución; volver a recibida la limpia', function () {
    $req = dpRequest();

    $this->dp->updateRequest($req, ['status' => 'in_progress'], $this->admin->id);
    expect($req->fresh()->resolved_at)->toBeNull();

    $this->dp->updateRequest($req, ['status' => 'completed'], $this->admin->id);
    expect($req->fresh()->status)->toBe(ArcoRequestStatus::Completed)
        ->and($req->fresh()->resolved_at)->not->toBeNull()
        ->and($req->fresh()->isOverdue())->toBeFalse();

    $this->dp->updateRequest($req, ['status' => 'received'], $this->admin->id);
    expect($req->fresh()->resolved_at)->toBeNull();

    $changes = AuditLog::query()->where('action', 'gdpr.request.status_changed')->orderBy('id')->get();
    expect($changes)->toHaveCount(3)
        ->and($changes[1]->old_values)->toBe(['status' => 'in_progress'])
        ->and($changes[1]->new_values['status'])->toBe('completed');
});

test('una solicitud abierta con plazo pasado figura vencida', function () {
    $req = dpRequest();
    $this->travel(31)->days();

    expect($req->fresh()->isOverdue())->toBeTrue();

    $this->dp->updateRequest($req, ['status' => 'rejected']);
    expect($req->fresh()->isOverdue())->toBeFalse();
});

// ── Consentimientos ──────────────────────────────────────────────────

test('otorgar, retirar y volver a otorgar deja el historial completo', function () {
    $base = ['patient_id' => $this->patient->id, 'purpose' => 'email', 'provided_text' => 'Acepto recibir correos.'];

    $this->dp->recordConsent($base + ['granted' => true], $this->admin->id);
    $withdrawn = $this->dp->recordConsent($base + ['granted' => false], $this->admin->id);
    $this->dp->recordConsent($base + ['granted' => true], $this->admin->id);
    $this->dp->recordConsent(['patient_id' => $this->patient->id, 'purpose' => 'sms', 'granted' => false], $this->admin->id);

    expect(PrivacyConsent::query()->where('purpose', 'email')->count())->toBe(3)
        ->and($withdrawn->fresh()->withdrawn_at)->not->toBeNull()
        ->and($withdrawn->fresh()->granted_at)->toBeNull();

    $current = $this->dp->currentConsents($this->patient)->keyBy('purpose');
    expect($current)->toHaveCount(2)
        ->and($current['email']->granted)->toBeTrue()
        ->and($current['sms']->granted)->toBeFalse()
        ->and(AuditLog::query()->where('action', 'gdpr.consent.withdrawn')->count())->toBe(2)
        ->and(AuditLog::query()->where('action', 'gdpr.consent.granted')->count())->toBe(2);

    expect(fn () => $withdrawn->update(['granted' => true]))->toThrow(LogicException::class)
        ->and(fn () => $withdrawn->delete())->toThrow(LogicException::class);
});

test('con una plantilla de consentimiento se guarda su texto literal y versión', function () {
    $tpl = DocumentTemplate::query()->create(['kind' => DocumentKind::Consent, 'version' => 3, 'name' => 'Datos personales', 'body' => 'Texto v3 de la clínica.', 'is_active' => true]);

    $c = $this->dp->recordConsent(['patient_id' => $this->patient->id, 'purpose' => 'research', 'granted' => true, 'provided_text' => 'ignorado', 'document_template_id' => $tpl->id]);
    $tpl->update(['body' => 'Texto cambiado después.']);

    expect($c->fresh()->provided_text)->toBe('Texto v3 de la clínica.')
        ->and($c->document_template_version)->toBe(3);

    $tpl->update(['is_active' => false]);
    expect(fn () => $this->dp->recordConsent(['patient_id' => $this->patient->id, 'purpose' => 'research', 'granted' => true, 'document_template_id' => $tpl->id]))
        ->toThrow(ValidationException::class);
});

// ── Retención y supresión parcial ────────────────────────────────────

test('la supresión vacía solo los datos permitidos y nunca borra al paciente', function () {
    dpPolicy('email');
    dpPolicy('identity');
    $req = dpRequest(['request_type' => 'erasure']);

    $result = $this->dp->executeErasure([
        'patient_id' => $this->patient->id,
        'categories' => ['email', 'identity', 'phone'],
        'rationale' => 'Pedido del titular',
        'request_id' => $req->id,
    ], $this->admin->id);

    $p = Patient::query()->find($this->patient->id);
    expect($p)->not->toBeNull()
        ->and($p->email)->toBeNull()
        ->and($p->billing_email)->toBeNull()
        ->and($p->document_number)->toBeNull()
        ->and($p->phone_e164)->not->toBeNull()
        ->and($p->first_names)->toBe($this->patient->first_names)
        ->and($result['erased'])->toBe(['email', 'identity'])
        ->and($result['retained'])->toBe(['phone']);

    $log = $result['log']->fresh();
    expect($log->fields_blanked)->toBe(['email' => 'email', 'billing_email' => 'email', 'document_number' => 'identity'])
        ->and($log->request_id)->toBe($req->id)
        ->and($log->executed_by)->toBe($this->admin->id)
        ->and($log->rationale)->toBe('Pedido del titular');

    // La auditoría nunca guarda los valores borrados.
    $audit = AuditLog::query()->where('action', 'gdpr.erasure.executed')->sole();
    expect(json_encode($audit->new_values))->not->toContain('titular@correo.test')
        ->and(json_encode($audit->new_values))->not->toContain($this->patient->document_number)
        ->and(fn () => $log->update(['rationale' => 'x']))->toThrow(LogicException::class);
});

test('se conserva lo que tiene bloqueo legal vigente o no tiene política', function () {
    dpPolicy('email', 0, ClinicClock::today()->addYear()->format('Y-m-d'));
    // Hoy (Lima) todavía bloquea; ayer ya no.
    dpPolicy('phone', 0, ClinicClock::today()->subDay()->format('Y-m-d'));
    dpPolicy('identity', 0, ClinicClock::today()->format('Y-m-d'));

    $result = $this->dp->executeErasure(['patient_id' => $this->patient->id, 'categories' => ['email', 'phone', 'identity']]);

    expect($result['erased'])->toBe(['phone'])
        ->and($result['retained'])->toBe(['email', 'identity'])
        ->and(Patient::query()->find($this->patient->id)->email)->toBe('titular@correo.test');

    // Aunque nada sea suprimible, la ejecución queda en la bitácora.
    $none = $this->dp->executeErasure(['patient_id' => $this->patient->id, 'categories' => ['email']]);
    expect($none['erased'])->toBe([])
        ->and($none['log']->fields_blanked)->toBeNull()
        ->and(ArcoErasureLog::query()->count())->toBe(2);
});

test('los años de retención corren desde la última modificación del paciente', function () {
    dpPolicy('phone', 1);

    DB::table('patients')->where('id', $this->patient->id)->update(['updated_at' => now()->subMonths(6)]);
    expect($this->dp->executeErasure(['patient_id' => $this->patient->id, 'categories' => ['phone']])['retained'])->toBe(['phone']);

    DB::table('patients')->where('id', $this->patient->id)->update(['updated_at' => now()->subYears(2)]);
    expect($this->dp->executeErasure(['patient_id' => $this->patient->id, 'categories' => ['phone']])['erased'])->toBe(['phone'])
        ->and(Patient::query()->find($this->patient->id)->phone_e164)->toBeNull();
});

test('paciente inexistente o de otra clínica: no escribe nada', function () {
    dpPolicy('email');
    $other = Clinic::query()->create(['trade_name' => 'Otra clínica']);
    $foreign = Patient::factory()->create(['clinic_id' => $other->id, 'email' => 'ajeno@correo.test']);

    expect($this->dp->executeErasure(['patient_id' => 999999, 'categories' => ['email']]))->toBeNull()
        ->and($this->dp->executeErasure(['patient_id' => $foreign->id, 'categories' => ['email']]))->toBeNull()
        ->and(ArcoErasureLog::withoutGlobalScope('clinic')->count())->toBe(0)
        ->and(AuditLog::withoutGlobalScope('clinic')->where('action', 'gdpr.erasure.executed')->count())->toBe(0)
        ->and(Patient::withoutGlobalScope('clinic')->find($foreign->id)->email)->toBe('ajeno@correo.test');
});

test('la supresión solo enlaza solicitudes del mismo paciente', function () {
    $otherPatient = Patient::factory()->create();
    $foreignReq = dpRequest(['patient_id' => $otherPatient->id, 'request_type' => 'erasure']);
    $ownReq = dpRequest(['request_type' => 'erasure']);

    expect($this->dp->executeErasure(['patient_id' => $this->patient->id, 'categories' => ['email'], 'request_id' => $foreignReq->id])['log']->request_id)->toBeNull()
        ->and($this->dp->executeErasure(['patient_id' => $this->patient->id, 'categories' => ['email'], 'request_id' => $ownReq->id])['log']->request_id)->toBe($ownReq->id);
});

test('una categoría fuera del vocabulario cerrado se rechaza', function () {
    expect(fn () => $this->dp->executeErasure(['patient_id' => $this->patient->id, 'categories' => ['clinical']]))
        ->toThrow(ValidationException::class)
        ->and(fn () => $this->dp->executeErasure(['patient_id' => $this->patient->id, 'categories' => []]))
        ->toThrow(ValidationException::class);
});

test('las políticas se editan, desactivan y eliminan; solo se listan las activas', function () {
    $a = dpPolicy('email', 5);
    $b = dpPolicy('clinical', 15);

    $this->dp->updatePolicy($a, ['retention_years' => 2, 'legal_hold_until' => '2030-01-31']);
    expect($a->fresh()->retention_years)->toBe(2)
        ->and($a->fresh()->legal_hold_until->format('Y-m-d'))->toBe('2030-01-31');

    $this->dp->updatePolicy($a, ['is_active' => false]);
    expect($this->dp->activePolicies()->pluck('data_category')->all())->toBe(['clinical']);

    $this->dp->deletePolicy($b);
    expect(RetentionPolicy::query()->count())->toBe(1)
        ->and(fn () => dpPolicy('phone', -1))->toThrow(ValidationException::class)
        // Una sola activa por categoría (una permisiva no puede anular un bloqueo legal).
        ->and(fn () => dpPolicy('clinical', 1))->not->toThrow(ValidationException::class)
        ->and(fn () => dpPolicy('clinical', 0))->toThrow(ValidationException::class);
});

test('reabrir una solicitud atendida limpia la resolución', function () {
    $req = dpRequest();
    $this->dp->updateRequest($req, ['status' => 'completed']);
    $this->dp->updateRequest($req, ['status' => 'in_progress']);

    expect($req->fresh()->resolved_at)->toBeNull();
});

// ── Incidentes ───────────────────────────────────────────────────────

test('registrar un incidente y comunicarlo sella la fecha y marca reportado', function () {
    $b = $this->dp->createBreach(['description' => 'Laptop extraviada', 'data_involved' => ['nombres', ' teléfonos ', ''], 'affected_people' => 40], $this->admin->id);

    expect($b->status)->toBe(DataBreachStatus::UnderReview)
        ->and($b->data_involved)->toBe(['nombres', 'teléfonos'])
        ->and($b->reported)->toBeFalse()
        ->and(AuditLog::query()->where('action', 'gdpr.breach.reported')->exists())->toBeTrue();

    $this->dp->updateBreach($b, ['status' => 'reported']);
    expect($b->fresh()->reported)->toBeTrue()
        ->and($b->fresh()->notified_authority_at)->not->toBeNull();

    $this->dp->updateBreach($b, ['status' => 'resolved']);
    expect($b->fresh()->reported)->toBeTrue();
});

// ── Exportación ──────────────────────────────────────────────────────

test('exporta identidad, consentimientos y solicitudes del titular en JSON', function () {
    dpRequest(['request_type' => 'portability']);
    $this->dp->recordConsent(['patient_id' => $this->patient->id, 'purpose' => 'email', 'granted' => true]);

    $response = $this->get(route('data-protection.export', $this->patient));

    $response->assertOk()->assertHeader('Content-Type', 'application/json; charset=UTF-8');
    expect($response->headers->get('Content-Disposition'))->toContain('datos-personales-'.$this->patient->clinical_record_number.'.json');

    $json = json_decode($response->getContent(), true);
    expect($json['patient_id'])->toBe($this->patient->id)
        ->and($json['data']['identity']['email'])->toBe('titular@correo.test')
        ->and($json['data']['identity']['document_number'])->toBe($this->patient->document_number)
        ->and($json['data']['consents'][0]['purpose'])->toBe('email')
        ->and($json['data']['requests'][0]['request_type'])->toBe('portability')
        ->and(AuditLog::query()->where('action', 'gdpr.data.exported')->where('auditable_id', $this->patient->id)->exists())->toBeTrue();
});

test('aislamiento por clínica en solicitudes y exportación', function () {
    dpRequest();
    $other = Clinic::query()->create(['trade_name' => 'Otra clínica']);
    $foreignAdmin = User::factory()->create(['clinic_id' => $other->id])->assignRole(UserRole::Admin->value);
    $this->actingAs($foreignAdmin);

    expect(ArcoRequest::query()->count())->toBe(0);
    $this->get(route('data-protection.export', $this->patient))->assertNotFound();

    $this->actingAs($this->admin);
    $req = ArcoRequest::query()->sole();
    $policy = dpPolicy('email');
    $breach = $this->dp->createBreach(['description' => 'x', 'data_involved' => []]);
    $this->actingAs($foreignAdmin);

    // Ids de otra clínica: el scope por clínica los vuelve inexistentes (404 en la app) y nada cambia.
    $page = fn () => Volt::test('pages.data-protection.index');
    expect(fn () => $page()->call('setRequestStatus', $req->id, 'completed'))->toThrow(ModelNotFoundException::class)
        ->and(fn () => $page()->call('deletePolicy', $policy->id))->toThrow(ModelNotFoundException::class)
        ->and(fn () => $page()->call('setBreachStatus', $breach->id, 'resolved'))->toThrow(ModelNotFoundException::class)
        ->and(fn () => $page()->call('pickPatient', $this->patient->id))->toThrow(ModelNotFoundException::class)
        ->and(ArcoRequest::withoutGlobalScope('clinic')->find($req->id)->status)->toBe(ArcoRequestStatus::Received)
        ->and(RetentionPolicy::withoutGlobalScope('clinic')->whereKey($policy->id)->exists())->toBeTrue();
});

// ── Permisos y pantalla ──────────────────────────────────────────────

test('reparto de permisos por rol igual que la referencia', function () {
    $dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);
    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);

    expect($dentist->can('gdpr.audit.read'))->toBeTrue()
        ->and($dentist->can('gdpr.retention.read'))->toBeTrue()
        ->and($dentist->can('gdpr.requests.write'))->toBeFalse()
        ->and($reception->can('gdpr.requests.write'))->toBeTrue()
        ->and($reception->can('gdpr.consents.write'))->toBeTrue()
        ->and($reception->can('gdpr.breaches.read'))->toBeTrue()
        ->and($reception->can('gdpr.breaches.write'))->toBeFalse()
        ->and($reception->can('gdpr.retention.read'))->toBeFalse()
        ->and($assistant->can('gdpr.consents.read'))->toBeTrue()
        ->and($assistant->can('gdpr.breaches.read'))->toBeFalse();
});

test('la pantalla carga, registra una solicitud y cambia su estado', function () {
    $this->get(route('data-protection.index'))->assertOk()->assertSee('Protección de datos')->assertSee('Solicitudes ARCO')->assertSee('Incidentes');

    Volt::test('pages.data-protection.index')
        ->call('pickPatient', $this->patient->id)
        ->call('openRequestForm')
        ->assertSet('reqForm.requester_email', 'titular@correo.test')
        ->set('reqForm.request_type', 'rectification')
        ->call('saveRequest')
        ->assertHasNoErrors()
        ->assertSee('Rectificación');

    $req = ArcoRequest::query()->sole();
    expect($req->patient_id)->toBe($this->patient->id);

    Volt::test('pages.data-protection.index')
        ->call('setRequestStatus', $req->id, 'completed')
        ->assertSee('Estado actualizado.');
    expect($req->fresh()->status)->toBe(ArcoRequestStatus::Completed);
});

test('la pantalla registra consentimientos, políticas, supresiones e incidentes', function () {
    Volt::test('pages.data-protection.index', ['tab' => 'consentimientos'])
        ->call('pickPatient', $this->patient->id)
        ->set('consentForm.purpose', 'sms')
        ->set('consentForm.granted', '0')
        ->call('saveConsent')
        ->assertHasNoErrors()
        ->assertSee('Retiro del consentimiento registrado.');
    expect(PrivacyConsent::query()->sole()->granted)->toBeFalse();

    Volt::test('pages.data-protection.index', ['tab' => 'retencion'])
        ->set('policyForm.data_category', 'email')
        ->set('policyForm.retention_years', '0')
        ->call('savePolicy')
        ->assertHasNoErrors()
        ->assertSee('Política creada.');

    Volt::test('pages.data-protection.index', ['tab' => 'supresion'])
        ->call('pickPatient', $this->patient->id)
        ->set('erasureCategories', ['email'])
        ->call('runErasure')
        ->assertSee('Suprimido: Correo electrónico.');
    expect(Patient::query()->find($this->patient->id)->email)->toBeNull();

    Volt::test('pages.data-protection.index', ['tab' => 'incidentes'])
        ->set('breachForm.description', 'Correo enviado a destinatario equivocado')
        ->set('breachForm.data_involved', 'nombre, correo')
        ->call('saveBreach')
        ->assertHasNoErrors()
        ->assertSee('Incidente registrado.');
    expect(DataBreach::query()->sole()->data_involved)->toBe(['nombre', 'correo']);
});

test('cada rol ve solo sus pestañas y no puede escribir sin permiso', function () {
    $dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->actingAs($dentist);

    $this->get(route('data-protection.index'))->assertOk()->assertSee('Retención')->assertDontSee('dp-tab-incidentes', false);
    Volt::test('pages.data-protection.index')->call('openRequestForm')->assertForbidden();

    $reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);
    $this->actingAs($reception);
    // Cambiar la pestaña desde el navegador no salta el permiso.
    Volt::test('pages.data-protection.index')->set('tab', 'retencion')->assertSet('tab', 'solicitudes')->assertDontSee('dp-politicas', false);

    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);
    $this->actingAs($this->admin);
    $this->dp->createBreach(['description' => 'Incidente confidencial', 'data_involved' => []]);
    $this->actingAs($assistant);
    Volt::test('pages.data-protection.index')->set('tab', 'incidentes')->assertSet('tab', 'solicitudes')->assertDontSee('Incidente confidencial');

    $this->actingAs($reception);
    Volt::test('pages.data-protection.index', ['tab' => 'incidentes'])->call('saveBreach')->assertForbidden();

    $nobody = User::factory()->create();
    $this->actingAs($nobody);
    $this->get(route('data-protection.index'))->assertForbidden();
    $this->get(route('data-protection.export', $this->patient))->assertForbidden();
});

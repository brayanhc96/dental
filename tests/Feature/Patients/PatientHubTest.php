<?php

use App\Enums\PatientStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Clinic;
use App\Models\MedicalHistory;
use App\Models\Patient;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function patientWithAllergy(): Patient
{
    $patient = Patient::factory()->create([
        'first_names' => 'Rosa',
        'paternal_surname' => 'Huanca',
        'preferred_name' => 'Rosita',
        'address' => 'Jr. Los Pinos 123',
        'district' => 'Miraflores',
        'occupation' => 'Docente',
    ]);

    MedicalHistory::query()->create([
        'clinic_id' => $patient->clinic_id,
        'patient_id' => $patient->id,
        'has_allergies' => true,
        'allergies' => 'Penicilina',
        'conditions' => [],
        'takes_anticoagulants' => false,
    ]);

    return $patient;
}

test('recepción no ve alergias, historia clínica ni galería clínica', function () {
    $patient = patientWithAllergy();
    $reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);
    $this->actingAs($reception);

    $this->get(route('patients.show', $patient))
        ->assertOk()
        ->assertSee('No tienes permiso para ver la anamnesis completa')
        ->assertSee('Alergia: Penicilina') // banner de riesgo (clinical.alerts.view)
        ->assertDontSee(route('patients.clinical', $patient), false)
        ->assertDontSee(route('patients.odontogram', $patient), false);

    $this->get(route('patients.show', [$patient, 'tab' => 'galeria']))
        ->assertOk()
        ->assertSee('No tienes permiso para verlas');

    $this->get(route('patients.show', [$patient, 'tab' => 'administracion']))
        ->assertOk()
        ->assertSee('Solo administración ve el registro de actividad')
        ->assertSee('Sin acceso a antecedentes clínicos');
});

test('administración ve alergias, enlaces clínicos y galería vacía con estado útil', function () {
    $patient = patientWithAllergy();
    $admin = User::query()->where('email', 'admin@consultorio.test')->first()
        ?? User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->actingAs($admin);

    $this->get(route('patients.show', $patient))
        ->assertOk()
        ->assertSee('Alergias: Penicilina')
        ->assertSee(route('patients.clinical', $patient), false)
        ->assertSee(route('patients.odontogram', $patient), false);

    $this->get(route('patients.show', [$patient, 'tab' => 'galeria']))
        ->assertOk()
        ->assertSee('Todavía no hay fotos ni radiografías');
});

test('las pestañas se navegan por URL y el tab desconocido cae en resumen', function () {
    $patient = patientWithAllergy();
    $admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->actingAs($admin);

    $this->get(route('patients.show', [$patient, 'tab' => 'datos']))
        ->assertOk()
        ->assertSee('Datos personales')
        ->assertSee('Miraflores')
        ->assertSee('Rosita');

    $this->get(route('patients.show', [$patient, 'tab' => 'no-existe']))
        ->assertOk()
        ->assertSee('Alertas médicas');

    Volt::test('pages.patients.show', ['patient' => $patient])
        ->call('selectTab', 'timeline')
        ->assertSet('tab', 'timeline')
        ->assertSee('Todavía no hay actividad');
});

test('la actividad reciente muestra la vista de la ficha al administrador', function () {
    $patient = patientWithAllergy();
    $admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->actingAs($admin);

    $this->get(route('patients.show', $patient));

    $this->get(route('patients.show', [$patient, 'tab' => 'administracion']))
        ->assertOk()
        ->assertSee('patients.viewed');

    expect(AuditLog::query()->where('action', 'patients.viewed')->where('auditable_id', $patient->id)->exists())->toBeTrue();
});

test('archivar y reactivar exigen permiso de archivo', function () {
    $patient = patientWithAllergy();
    $admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);

    $this->actingAs($reception);
    $this->get(route('patients.show', [$patient, 'tab' => 'administracion']))
        ->assertOk()
        ->assertDontSee('Archivar paciente');

    $this->actingAs($admin);
    Volt::test('pages.patients.show', ['patient' => $patient])
        ->set('tab', 'administracion')
        ->call('archive')
        ->assertOk();

    expect($patient->refresh()->status)->toBe(PatientStatus::Archived);

    Volt::test('pages.patients.show', ['patient' => $patient])->call('unarchive');
    expect($patient->refresh()->status)->toBe(PatientStatus::Active);
});

test('un paciente de otra clínica no se abre (404)', function () {
    $other = Clinic::query()->create(['trade_name' => 'Remota']);
    $foreign = Patient::factory()->create(['clinic_id' => $other->id]);

    $admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->actingAs($admin);

    $this->get(route('patients.show', $foreign))->assertNotFound();
});

test('alta y edición guardan apodo, dirección, distrito y ocupación', function () {
    $reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);
    $this->actingAs($reception);

    Volt::test('pages.patients.form')
        ->set('document_number', '70707070')
        ->set('first_names', 'Luis')
        ->set('paternal_surname', 'Ramos')
        ->set('birth_date', '1985-02-10')
        ->set('preferred_name', 'Lucho')
        ->set('address', 'Av. Arequipa 555')
        ->set('district', 'Lince')
        ->set('occupation', 'Chofer')
        ->set('data_consent', true)
        ->call('save')
        ->assertHasNoErrors();

    $patient = Patient::query()->where('document_number', '70707070')->firstOrFail();
    expect($patient->preferred_name)->toBe('Lucho')
        ->and($patient->district)->toBe('Lince');

    Volt::test('pages.patients.form', ['patient' => $patient])
        ->set('district', 'Surco')
        ->set('paternal_surname', '')
        ->call('save')
        ->assertHasErrors(['paternal_surname']);

    Volt::test('pages.patients.form', ['patient' => $patient])
        ->set('district', 'Surco')
        ->call('save')
        ->assertHasNoErrors();

    expect($patient->refresh()->district)->toBe('Surco');
});

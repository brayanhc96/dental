<?php

use App\Enums\AllergySeverity;
use App\Enums\DocumentKind;
use App\Enums\UserRole;
use App\Models\MedicalHistory;
use App\Models\Patient;
use App\Models\PatientAllergy;
use App\Models\PatientCondition;
use App\Models\PatientEmergencyContact;
use App\Models\PatientMedication;
use App\Models\User;
use App\Services\ClinicalPdfService;
use App\Services\PatientBackgroundService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->patient = Patient::factory()->create();
    $this->dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
});

function backgroundService(): PatientBackgroundService
{
    return app(PatientBackgroundService::class);
}

test('el odontólogo agrega y edita una alergia normalizada', function () {
    $this->actingAs($this->dentist);

    $row = backgroundService()->save($this->patient, 'allergy', [
        'agent' => ' Penicilina ',
        'severity' => 'severe',
        'reaction' => 'Urticaria',
    ]);

    expect($row)->toBeInstanceOf(PatientAllergy::class)
        ->and($row->agent)->toBe('Penicilina')
        ->and($row->severity)->toBe(AllergySeverity::Severe)
        ->and($row->clinic_id)->toBe($this->patient->clinic_id);

    backgroundService()->save($this->patient, 'allergy', ['agent' => 'Látex', 'severity' => 'mild'], $row->id);

    expect(PatientAllergy::query()->where('patient_id', $this->patient->id)->count())->toBe(1)
        ->and($row->fresh()->agent)->toBe('Látex');
});

test('se guardan medicación, condiciones y contactos con un solo contacto principal', function () {
    $this->actingAs($this->dentist);

    backgroundService()->save($this->patient, 'medication', ['name' => 'Warfarina', 'dose' => '5 mg', 'frequency' => '1 vez al día']);
    backgroundService()->save($this->patient, 'condition', ['catalog_key' => 'diabetes']);
    $first = backgroundService()->save($this->patient, 'contact', ['name' => 'Rosa Quispe', 'phone' => '+51 999 888 777', 'is_primary' => true]);
    $second = backgroundService()->save($this->patient, 'contact', ['name' => 'Luis Quispe', 'phone' => '987654321', 'is_primary' => true]);

    expect(PatientMedication::query()->count())->toBe(1)
        ->and(PatientCondition::query()->first()->name)->toBe('Diabetes')
        ->and($first->fresh()->is_primary)->toBeFalse()
        ->and($second->fresh()->is_primary)->toBeTrue()
        ->and(PatientEmergencyContact::query()->where('is_primary', true)->count())->toBe(1);
});

test('la validación rechaza datos inválidos', function () {
    $this->actingAs($this->dentist);

    expect(fn () => backgroundService()->save($this->patient, 'allergy', ['agent' => '', 'severity' => 'severe']))
        ->toThrow(ValidationException::class);
    expect(fn () => backgroundService()->save($this->patient, 'allergy', ['agent' => 'X', 'severity' => 'extrema']))
        ->toThrow(ValidationException::class);
    expect(fn () => backgroundService()->save($this->patient, 'contact', ['name' => 'A', 'phone' => 'abc']))
        ->toThrow(ValidationException::class);
    expect(fn () => backgroundService()->save($this->patient, 'condition', ['catalog_key' => '', 'name' => '']))
        ->toThrow(ValidationException::class);
});

test('quitar una fila la archiva (soft delete) y deja auditoría', function () {
    $this->actingAs($this->dentist);

    $row = backgroundService()->save($this->patient, 'medication', ['name' => 'Ibuprofeno']);
    backgroundService()->remove($this->patient, 'medication', $row->id);

    expect(PatientMedication::query()->count())->toBe(0)
        ->and(PatientMedication::withTrashed()->count())->toBe(1);

    $this->assertDatabaseHas('audit_logs', ['action' => 'patient_background.medication_removed']);
});

test('recepción y asistente no pueden editar antecedentes', function (UserRole $role) {
    $this->actingAs(User::factory()->create()->assignRole($role->value));

    expect(fn () => backgroundService()->save($this->patient, 'allergy', ['agent' => 'Polen', 'severity' => 'mild']))
        ->toThrow(AuthorizationException::class);
    expect(PatientAllergy::query()->count())->toBe(0);
})->with([UserRole::Receptionist, UserRole::Assistant]);

test('no se puede tocar una fila de otro paciente', function () {
    $this->actingAs($this->dentist);
    $other = Patient::factory()->create();
    $row = backgroundService()->save($other, 'allergy', ['agent' => 'Polen', 'severity' => 'mild']);

    expect(fn () => backgroundService()->save($this->patient, 'allergy', ['agent' => 'Hack', 'severity' => 'mild'], $row->id))
        ->toThrow(ModelNotFoundException::class);
});

test('el componente muestra, agrega y quita desde la UI', function () {
    $this->actingAs($this->dentist);

    Volt::test('pages.patients.background', ['patient' => $this->patient])
        ->call('add', 'allergy')
        ->set('form.agent', 'Amoxicilina')
        ->set('form.severity', 'moderate')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Amoxicilina')
        ->assertSee('Moderada');

    $row = PatientAllergy::query()->firstOrFail();

    Volt::test('pages.patients.background', ['patient' => $this->patient])
        ->call('add', 'allergy')
        ->set('form.agent', '')
        ->call('save')
        ->assertHasErrors(['form.agent'])
        ->call('cancel')
        ->call('remove', 'allergy', $row->id)
        ->assertDontSee('Amoxicilina');
});

test('recepción no puede montar el componente de antecedentes', function () {
    $this->actingAs(User::factory()->create()->assignRole(UserRole::Receptionist->value));

    Volt::test('pages.patients.background', ['patient' => $this->patient])->assertForbidden();
});

test('el modelo usa el texto heredado solo si no hay filas nuevas (sin duplicar)', function () {
    MedicalHistory::query()->create([
        'clinic_id' => 1,
        'patient_id' => $this->patient->id,
        'has_allergies' => true,
        'allergies' => 'Penicilina',
        'conditions' => ['diabetes'],
    ]);

    // Sin filas nuevas: se usa el texto heredado.
    expect($this->patient->fresh()->allergyAlerts())->toBe(['Penicilina']);

    $this->actingAs($this->dentist);
    backgroundService()->save($this->patient, 'allergy', ['agent' => 'Látex', 'severity' => 'severe']);

    // Con filas nuevas: solo ellas (sin duplicar el texto heredado).
    $alerts = $this->patient->fresh()->allergyAlerts();
    expect($alerts)->toBe(['Látex (grave)'])
        ->and($this->patient->fresh()->alertBanner())->toContain('Alergia: Látex (grave)')
        ->not->toContain('Alergia: Penicilina');
});

test('las alergias normalizadas salen en el banner de recepción pero no la reacción', function () {
    $this->actingAs($this->dentist);
    backgroundService()->save($this->patient, 'allergy', ['agent' => 'Lidocaína', 'severity' => 'severe', 'reaction' => 'Reacción confidencial']);
    backgroundService()->save($this->patient, 'condition', ['catalog_key' => 'diabetes']);
    backgroundService()->save($this->patient, 'condition', ['catalog_key' => '', 'name' => 'Condición privada']);

    $this->actingAs(User::factory()->create()->assignRole(UserRole::Receptionist->value));

    $this->get(route('patients.show', $this->patient))
        ->assertOk()
        ->assertSee('Lidocaína (grave)')
        ->assertSee('data-allergy-alert', false)
        ->assertSee('Diabetes')
        ->assertDontSee('Reacción confidencial')
        ->assertDontSee('Condición privada');
});

test('la alerta de alergias aparece en la historia clínica y el odontograma', function () {
    $this->actingAs($this->dentist);
    backgroundService()->save($this->patient, 'allergy', ['agent' => 'Látex', 'severity' => 'moderate']);

    $this->get(route('patients.clinical', $this->patient))
        ->assertOk()
        ->assertSee('data-allergy-alert', false)
        ->assertSee('Látex (moderada)');

    $this->get(route('patients.odontogram', $this->patient))
        ->assertOk()
        ->assertSee('data-allergy-alert', false);
});

test('la receta en PDF incluye las alergias', function () {
    $this->actingAs($this->dentist);
    backgroundService()->save($this->patient, 'allergy', ['agent' => 'Ibuprofeno', 'severity' => 'severe']);

    $html = app(ClinicalPdfService::class)->html($this->patient, $this->dentist, DocumentKind::Prescription);

    expect($html)->toContain('ALERGIAS:')->toContain('Ibuprofeno (grave)');

    $consent = app(ClinicalPdfService::class)->html($this->patient, $this->dentist, DocumentKind::Consent);

    expect($consent)->not->toContain('ALERGIAS:');
});

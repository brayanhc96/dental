<?php

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\MedicalHistory;
use App\Models\Patient;
use App\Models\PatientAllergy;
use App\Models\PatientEmergencyContact;
use App\Models\PatientMedication;
use App\Models\PatientSystemicDisease;
use App\Models\User;
use App\Services\PatientClinicalService;
use App\Services\PrescriptionService;
use App\Support\PatientsClinical\LegacyMedicalHistoryImporter;
use App\Support\PatientsClinical\LegacySync;
use Database\Seeders\Permissions\PatientsClinicalPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(PatientsClinicalPermissionsSeeder::class);

    $this->dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->actingAs($this->dentist);
    $this->service = app(PatientClinicalService::class);
    $this->patient = Patient::factory()->create();
});

function legacyHistory(Patient $patient, array $overrides = []): MedicalHistory
{
    return MedicalHistory::query()->create([
        'clinic_id' => $patient->clinic_id,
        'patient_id' => $patient->id,
        'has_allergies' => true,
        'allergies' => 'Penicilina',
        'current_medications' => "Losartán 50 mg\nMetformina 850 mg",
        'current_illnesses' => 'Gastritis crónica',
        'takes_anticoagulants' => true,
        'is_pregnant' => true,
        'conditions' => ['diabetes', 'hypertension', 'other'],
        'conditions_other' => 'Asma leve',
        ...$overrides,
    ]);
}

/** Lo que hoy ven recepción (banner), quien tiene clinical.view (alertas) y recetas (aviso). */
function legacyOutputs(Patient $patient, User $viewer): array
{
    $patient = Patient::query()->findOrFail($patient->id);

    return [
        'banner' => $patient->alertBanner(),
        'alerts' => $patient->medicalAlerts($viewer),
        'rx' => app(PrescriptionService::class)->warnings($patient),
    ];
}

test('la migración copia la anamnesis existente sin borrar las columnas antiguas y sin duplicar', function () {
    $history = legacyHistory($this->patient);

    expect((new LegacyMedicalHistoryImporter)->importAll())->toBe(1);

    expect(PatientAllergy::query()->where('patient_id', $this->patient->id)->pluck('name')->all())->toBe(['Penicilina'])
        ->and(PatientMedication::query()->where('patient_id', $this->patient->id)->pluck('name')->all())->toBe(['Losartán 50 mg', 'Metformina 850 mg']);

    $diseases = PatientSystemicDisease::query()->where('patient_id', $this->patient->id)->orderBy('id')->get();
    expect($diseases->pluck('name')->all())->toBe(['Diabetes', 'Hipertensión', 'Asma leve', 'Gastritis crónica'])
        ->and($diseases->pluck('legacy_code')->all())->toBe(['diabetes', 'hypertension', 'other', null])
        ->and($diseases->firstWhere('legacy_code', 'diabetes')->is_critical)->toBeTrue();

    $fresh = $history->fresh();
    expect($fresh->allergies)->toBe('Penicilina')
        ->and($fresh->current_medications)->toBe("Losartán 50 mg\nMetformina 850 mg")
        ->and($fresh->conditions)->toBe(['diabetes', 'hypertension', 'other'])
        ->and($fresh->normalized_at)->not->toBeNull();

    // Volver a correrla no duplica nada.
    expect((new LegacyMedicalHistoryImporter)->importAll())->toBe(0)
        ->and(PatientAllergy::query()->count())->toBe(1)
        ->and(PatientSystemicDisease::query()->count())->toBe(4);
});

test('banner, alertas y aviso de recetas quedan idénticos tras copiar y tras guardar sin cambios', function () {
    legacyHistory($this->patient);
    $before = legacyOutputs($this->patient, $this->dentist);

    $this->service->ensureNormalized($this->patient);
    expect(legacyOutputs($this->patient, $this->dentist))->toBe($before);

    // Guardar sin cambiar nada desde la pantalla nueva vuelve a escribir el resumen: debe salir igual.
    $allergy = PatientAllergy::query()->where('patient_id', $this->patient->id)->firstOrFail();
    $this->service->saveEntry($this->patient, 'allergy', ['name' => 'Penicilina', 'severity' => 'medium'], $allergy->id);
    expect(legacyOutputs($this->patient, $this->dentist))->toBe($before);
});

test('un texto largo se conserva completo y el resumen no cambia', function () {
    $long = str_repeat('Alergia a antiinflamatorios no esteroideos (ibuprofeno, naproxeno) ', 3);
    legacyHistory($this->patient, ['allergies' => trim($long)]);
    $before = legacyOutputs($this->patient, $this->dentist);

    $this->service->ensureNormalized($this->patient);
    $row = PatientAllergy::query()->firstOrFail();

    expect(mb_strlen($row->name))->toBeLessThanOrEqual(100)
        ->and($row->notes)->toContain(trim($long));

    app(LegacySync::class)->sync($this->patient->id);
    expect(legacyOutputs($this->patient, $this->dentist))->toBe($before);
});

test('«tiene alergias» sin detalle sigue mostrando la alerta después de normalizar', function () {
    legacyHistory($this->patient, ['allergies' => null, 'has_allergies' => true]);
    $before = legacyOutputs($this->patient, $this->dentist);

    $this->service->ensureNormalized($this->patient);
    app(LegacySync::class)->sync($this->patient->id);

    expect(PatientAllergy::query()->value('name'))->toBe(LegacySync::UNSPECIFIED_ALLERGY)
        ->and(legacyOutputs($this->patient, $this->dentist))->toBe($before)
        ->and($this->patient->fresh()->alertBanner())->toContain('Alergias');
});

test('añadir y quitar alergias actualiza el banner y el aviso de recetas; quitar solo archiva', function () {
    legacyHistory($this->patient, ['has_allergies' => false, 'allergies' => null]);

    $latex = $this->service->saveEntry($this->patient, 'allergy', ['name' => 'Látex', 'type' => 'material', 'severity' => 'high', 'reaction' => 'Urticaria']);
    $this->service->saveEntry($this->patient, 'allergy', ['name' => 'Ibuprofeno', 'type' => 'drug']);

    expect($this->patient->fresh()->alertBanner())->toContain('Alergia: Látex; Ibuprofeno')
        ->and(app(PrescriptionService::class)->warnings($this->patient->fresh())['allergies'])->toBe(['Alergias: Látex; Ibuprofeno']);

    $this->service->archiveEntry($this->patient, 'allergy', $latex->id);

    expect(PatientAllergy::query()->find($latex->id)->status)->toBe('archived')
        ->and($this->service->history($this->patient)['allergies']->pluck('name')->all())->toBe(['Ibuprofeno'])
        ->and(MedicalHistory::query()->where('patient_id', $this->patient->id)->value('allergies'))->toBe('Ibuprofeno');

    $ibu = PatientAllergy::query()->where('name', 'Ibuprofeno')->firstOrFail();
    $this->service->archiveEntry($this->patient, 'allergy', $ibu->id);
    $history = MedicalHistory::query()->where('patient_id', $this->patient->id)->firstOrFail();

    expect($history->has_allergies)->toBeFalse()->and($history->allergies)->toBeNull();
});

test('las condiciones frecuentes alimentan el banner de riesgo de recepción', function () {
    legacyHistory($this->patient, ['conditions' => [], 'conditions_other' => null, 'current_illnesses' => null, 'has_allergies' => false, 'allergies' => null, 'is_pregnant' => false, 'takes_anticoagulants' => false]);

    Volt::test('pages.patients-clinical.index', ['patient' => $this->patient])
        ->call('startEntry', 'disease')
        ->call('pickCondition', 'diabetes')
        ->assertSet('form.name', 'Diabetes')
        ->call('saveEntry')
        ->assertHasNoErrors();

    expect($this->patient->fresh()->alertBanner())->toBe(['Diabetes']);

    $row = PatientSystemicDisease::query()->where('legacy_code', 'diabetes')->firstOrFail();
    $this->service->archiveEntry($this->patient, 'disease', $row->id);

    expect($this->patient->fresh()->alertBanner())->toBe([]);
});

test('alertas como DentalPin: solo alergias altas o críticas, embarazo, lactancia, anticoagulantes, anestesia y enfermedades críticas', function () {
    $this->service->saveEntry($this->patient, 'allergy', ['name' => 'Polen', 'severity' => 'medium']);
    $this->service->saveEntry($this->patient, 'allergy', ['name' => 'Penicilina', 'severity' => 'critical', 'reaction' => 'Anafilaxia']);
    $this->service->saveEntry($this->patient, 'disease', ['name' => 'Cardiopatía isquémica', 'is_critical' => true]);
    $this->service->saveEntry($this->patient, 'disease', ['name' => 'Gastritis']);
    $this->service->updateContext($this->patient, [
        'is_pregnant' => true, 'pregnancy_week' => 20, 'is_lactating' => true,
        'takes_anticoagulants' => true, 'anticoagulant_medication' => 'Warfarina', 'inr_value' => '2.5',
        'anesthesia_reaction' => true, 'anesthesia_reaction_details' => 'Taquicardia',
    ]);

    $titles = collect($this->service->alerts($this->patient))->pluck('title', 'type');
    $all = collect($this->service->alerts($this->patient));

    expect($all->pluck('title')->all())->toBe([
        'Alergia: Penicilina', 'Embarazada (20 semanas)', 'En periodo de lactancia',
        'Anticoagulantes: Warfarina', 'Reacción adversa a la anestesia', 'Cardiopatía isquémica',
    ])
        ->and($all->firstWhere('type', 'anticoagulant')['details'])->toBe('INR: 2.50')
        ->and($all->firstWhere('type', 'anticoagulant')['severity'])->toBe('critical')
        ->and($titles->has('lactating'))->toBeTrue();
});

test('el contexto médico limpia los detalles de casillas desmarcadas y valida rangos', function () {
    $this->service->updateContext($this->patient, ['is_pregnant' => true, 'pregnancy_week' => 12, 'smoker' => true, 'smoking_frequency' => '5 al día']);
    $this->service->updateContext($this->patient, ['is_pregnant' => false, 'pregnancy_week' => 12, 'smoker' => false, 'smoking_frequency' => '5 al día', 'alcohol_consumption' => 'occasional']);

    $history = MedicalHistory::query()->where('patient_id', $this->patient->id)->firstOrFail();
    expect($history->pregnancy_week)->toBeNull()
        ->and($history->smoking_frequency)->toBeNull()
        ->and($history->alcohol_consumption)->toBe('occasional');

    expect(fn () => $this->service->updateContext($this->patient, ['is_pregnant' => true, 'pregnancy_week' => 50]))->toThrow(ValidationException::class);
    expect(fn () => $this->service->updateContext($this->patient, ['takes_anticoagulants' => true, 'inr_value' => 25]))->toThrow(ValidationException::class);
});

test('el contacto de emergencia se guarda, se archiva y se reactiva en la misma fila', function () {
    $contact = $this->service->saveEmergencyContact($this->patient, ['name' => 'Rosa Quispe', 'relationship' => 'parent', 'phone' => '+51 987 654 321']);
    $this->service->archiveEmergencyContact($this->patient);

    expect($this->service->emergencyContact($this->patient))->toBeNull()
        ->and(PatientEmergencyContact::query()->find($contact->id)->status)->toBe('archived');

    $again = $this->service->saveEmergencyContact($this->patient, ['name' => 'Luis Quispe', 'phone' => '987654321']);

    expect($again->id)->toBe($contact->id)
        ->and($this->service->emergencyContact($this->patient)->name)->toBe('Luis Quispe');

    expect(fn () => $this->service->saveEmergencyContact($this->patient, ['name' => 'X', 'phone' => 'llamar']))->toThrow(ValidationException::class);
});

test('la pantalla añade, edita y quita antecedentes con errores en el formulario', function () {
    Volt::test('pages.patients-clinical.index', ['patient' => $this->patient])
        ->call('startEntry', 'allergy')
        ->set('form.name', '')
        ->call('saveEntry')
        ->assertHasErrors(['form.name'])
        ->set('form.name', 'Amoxicilina')
        ->set('form.severity', 'high')
        ->call('saveEntry')
        ->assertHasNoErrors()
        ->assertSee('Amoxicilina')
        ->assertSee('Alergia: Amoxicilina');

    $row = PatientAllergy::query()->firstOrFail();

    Volt::test('pages.patients-clinical.index', ['patient' => $this->patient])
        ->call('startEntry', 'allergy', $row->id)
        ->assertSet('form.name', 'Amoxicilina')
        ->set('form.reaction', 'Edema')
        ->call('saveEntry')
        ->assertSee('Edema')
        ->call('archiveEntry', 'allergy', $row->id)
        ->assertSee('Sin alergias registradas.');

    Volt::test('pages.patients-clinical.index', ['patient' => $this->patient])
        ->call('editEmergency')
        ->set('form.name', 'Rosa Quispe')
        ->set('form.phone', '')
        ->call('saveEmergency')
        ->assertHasErrors(['form.phone'])
        ->set('form.phone', '987654321')
        ->call('saveEmergency')
        ->assertHasNoErrors()
        ->assertSee('Rosa Quispe');
});

test('cada cambio se audita sin guardar el contenido clínico', function () {
    $this->service->saveEntry($this->patient, 'allergy', ['name' => 'Penicilina secreta']);

    $log = AuditLog::query()->where('action', 'patients_clinical.allergy.created')->firstOrFail();
    expect($log->auditable_id)->toBe($this->patient->id)
        ->and(json_encode($log->new_values))->not->toContain('Penicilina secreta');
});

test('recepción y asistente ven y editan solo el contacto de emergencia', function (UserRole $role) {
    legacyHistory($this->patient);
    $this->service->saveEmergencyContact($this->patient, ['name' => 'Rosa Quispe', 'phone' => '987654321']);
    $this->actingAs(User::factory()->create()->assignRole($role->value));

    $this->get(route('patients.medical-history', $this->patient))
        ->assertOk()
        ->assertSee('Rosa Quispe')
        ->assertDontSee('Asma leve')
        ->assertDontSee('Alergias')
        ->assertDontSee('Losartán');

    Volt::test('pages.patients-clinical.index', ['patient' => $this->patient])
        ->call('startEntry', 'allergy')
        ->assertForbidden();

    Volt::test('pages.patients-clinical.index', ['patient' => $this->patient])
        ->call('editEmergency')
        ->set('form.phone', '999888777')
        ->call('saveEmergency')
        ->assertHasNoErrors();

    expect(PatientEmergencyContact::query()->value('phone'))->toBe('999888777')
        ->and(fn () => $this->service->saveEntry($this->patient, 'allergy', ['name' => 'X']))->toThrow(AuthorizationException::class);
})->with([UserRole::Receptionist, UserRole::Assistant]);

test('sin permisos del módulo no se entra; el odontólogo ve el enlace en la ficha', function () {
    $this->get(route('patients.show', $this->patient))->assertOk()->assertSee(route('patients.medical-history', $this->patient), false);
    $this->get(route('patients.medical-history', $this->patient))->assertOk()->assertSee('Contexto médico');

    Role::findByName(UserRole::Receptionist->value)->revokePermissionTo(PatientsClinicalPermissionsSeeder::EMERGENCY);
    $this->actingAs(User::factory()->create()->assignRole(UserRole::Receptionist->value));

    $this->get(route('patients.medical-history', $this->patient))->assertForbidden();
});

test('no se puede tocar un antecedente de otro paciente', function () {
    $other = Patient::factory()->create();
    $row = $this->service->saveEntry($other, 'allergy', ['name' => 'Látex']);

    expect(fn () => $this->service->archiveEntry($this->patient, 'allergy', $row->id))->toThrow(ModelNotFoundException::class);
    expect(PatientAllergy::query()->find($row->id)->status)->toBe('active');
});

test('el seeder del módulo es idempotente y reparte los permisos como DentalPin (sin historia clínica al asistente)', function () {
    $this->seed(PatientsClinicalPermissionsSeeder::class);

    expect(Role::findByName(UserRole::Dentist->value)->hasPermissionTo('patients_clinical.medical.write'))->toBeTrue()
        ->and(Role::findByName(UserRole::Assistant->value)->hasPermissionTo('patients_clinical.medical.read'))->toBeFalse()
        ->and(Role::findByName(UserRole::Assistant->value)->hasPermissionTo('patients_clinical.emergency.write'))->toBeTrue()
        ->and(Role::findByName(UserRole::Receptionist->value)->hasPermissionTo('patients_clinical.emergency.read'))->toBeTrue();
});

test('«sin alergias» con texto se copia archivado y no enciende el banner', function () {
    legacyHistory($this->patient, ['has_allergies' => false, 'allergies' => 'Ninguna']);
    $before = legacyOutputs($this->patient, $this->dentist);

    $this->service->ensureNormalized($this->patient);
    $this->service->saveEntry($this->patient, 'medication', ['name' => 'Paracetamol']);

    expect(PatientAllergy::query()->value('status'))->toBe('archived')
        ->and(PatientAllergy::query()->value('name'))->toBe('Ninguna')
        ->and(legacyOutputs($this->patient, $this->dentist)['banner'])->toBe($before['banner'])
        ->and(MedicalHistory::query()->where('patient_id', $this->patient->id)->value('has_allergies'))->toBeFalse();
});

test('el texto de «otra condición» sin la casilla marcada no se pierde', function () {
    legacyHistory($this->patient, ['conditions' => ['diabetes'], 'conditions_other' => 'Migraña', 'current_illnesses' => null]);
    $before = legacyOutputs($this->patient, $this->dentist);

    $this->service->ensureNormalized($this->patient);
    $this->service->saveEntry($this->patient, 'medication', ['name' => 'Paracetamol']);

    expect(PatientSystemicDisease::query()->pluck('name')->all())->toContain('Migraña')
        ->and(MedicalHistory::query()->where('patient_id', $this->patient->id)->value('conditions_other'))->toBe('Migraña')
        ->and(legacyOutputs($this->patient, $this->dentist)['banner'])->toBe($before['banner']);
});

test('guardar el contexto no convierte «sin dato» en «No»', function () {
    legacyHistory($this->patient, ['is_pregnant' => null, 'takes_anticoagulants' => true, 'smoker' => null]);

    Volt::test('pages.patients-clinical.index', ['patient' => $this->patient])
        ->call('editContext')
        ->assertSet('form.is_pregnant', null)
        ->set('form.bruxism', true)
        ->call('saveContext')
        ->assertHasNoErrors()
        ->assertSee('Sin dato');

    $history = MedicalHistory::query()->where('patient_id', $this->patient->id)->firstOrFail();
    expect($history->is_pregnant)->toBeNull()
        ->and($history->smoker)->toBeNull()
        ->and($history->takes_anticoagulants)->toBeTrue()
        ->and($history->bruxism)->toBeTrue();
});

test('renombrar una condición de la lista le quita el código y sale del banner', function () {
    legacyHistory($this->patient, ['conditions' => ['diabetes'], 'conditions_other' => null, 'current_illnesses' => null, 'has_allergies' => false, 'allergies' => null, 'is_pregnant' => false, 'takes_anticoagulants' => false]);
    $this->service->ensureNormalized($this->patient);
    $row = PatientSystemicDisease::query()->where('legacy_code', 'diabetes')->firstOrFail();

    $this->service->saveEntry($this->patient, 'disease', ['name' => 'Prediabetes', 'legacy_code' => 'diabetes'], $row->id);

    expect($row->fresh()->legacy_code)->toBeNull()
        ->and($this->patient->fresh()->alertBanner())->toBe([]);
});

test('lo escrito en notas de una fila copiada no llega al banner', function () {
    $long = str_repeat('Alergia a antiinflamatorios no esteroideos ', 4);
    legacyHistory($this->patient, ['allergies' => trim($long)]);
    $this->service->ensureNormalized($this->patient);
    $row = PatientAllergy::query()->firstOrFail();

    $this->service->saveEntry($this->patient, 'allergy', ['name' => $row->name, 'notes' => $row->notes.' NOTA INTERNA'], $row->id);

    expect(implode(' ', $this->patient->fresh()->alertBanner()))->not->toContain('NOTA INTERNA')
        ->and($row->fresh()->notes)->toContain('NOTA INTERNA');
});

test('un paciente sin anamnesis recibe una al guardar y el banner la lee', function () {
    $this->service->saveEntry($this->patient, 'allergy', ['name' => 'Látex']);

    expect($this->patient->fresh()->alertBanner())->toBe(['Alergia: Látex']);
});

test('alergia con texto y casilla sin marcar: una negación se archiva; un texto real pasa a alerta (decisión de seguridad)', function () {
    legacyHistory($this->patient, ['has_allergies' => null, 'allergies' => 'No refiere']);
    $this->service->ensureNormalized($this->patient);
    $this->service->saveEntry($this->patient, 'medication', ['name' => 'Paracetamol']);

    expect(PatientAllergy::query()->value('status'))->toBe('archived')
        ->and($this->patient->fresh()->alertBanner())->not->toContain('Alergia: No refiere');

    $other = Patient::factory()->create();
    legacyHistory($other, ['has_allergies' => null, 'allergies' => 'Penicilina']);
    expect($other->fresh()->alertBanner())->not->toContain('Alergia: Penicilina');

    $this->service->ensureNormalized($other);
    $this->service->saveEntry($other, 'medication', ['name' => 'Paracetamol']);

    // Antes el texto quedaba oculto por la casilla vacía; ahora la alergia se muestra.
    expect($other->fresh()->alertBanner())->toContain('Alergia: Penicilina');
});

test('editar sin cambios desde el formulario una fila copiada larga no recorta el banner', function () {
    $long = str_repeat('Alergia a antiinflamatorios no esteroideos ', 4);
    legacyHistory($this->patient, ['allergies' => trim($long)]);
    $before = legacyOutputs($this->patient, $this->dentist);
    $this->service->ensureNormalized($this->patient);
    $row = PatientAllergy::query()->firstOrFail();

    Volt::test('pages.patients-clinical.index', ['patient' => $this->patient])
        ->call('startEntry', 'allergy', $row->id)
        ->call('saveEntry')
        ->assertHasNoErrors();

    expect(legacyOutputs($this->patient, $this->dentist))->toBe($before);
});

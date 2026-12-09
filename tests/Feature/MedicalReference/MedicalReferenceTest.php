<?php

use App\Enums\UserRole;
use App\Models\Clinic;
use App\Models\Patient;
use App\Models\PatientMedication;
use App\Models\PatientSystemicDisease;
use App\Models\ReferenceAllergy;
use App\Models\ReferenceContraindication;
use App\Models\ReferenceInteraction;
use App\Models\ReferenceMedication;
use App\Models\User;
use App\Services\MedicalReferenceService;
use App\Support\ClinicContext;
use Database\Seeders\Permissions\MedicalReferencePermissionsSeeder;
use Database\Seeders\Permissions\PatientsClinicalPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(PatientsClinicalPermissionsSeeder::class);
    $this->seed(MedicalReferencePermissionsSeeder::class);
    $this->admin = User::query()->where('email', 'admin@consultorio.test')->firstOrFail();
    $this->actingAs($this->admin);
    $this->svc = app(MedicalReferenceService::class);
});

afterEach(fn () => ClinicContext::clear());

function mrPatientEntry(string $model, Patient $patient, string $name, ?int $referenceId, string $status = 'active')
{
    $row = new $model(['name' => $name]);
    $row->forceFill(['clinic_id' => $patient->clinic_id, 'patient_id' => $patient->id, 'status' => $status, 'reference_id' => $referenceId])->save();

    return $row;
}

test('crear, buscar (sin distinguir mayúsculas), renombrar y desactivar en las cuatro listas', function () {
    foreach (array_keys(MedicalReferenceService::LISTS) as $list) {
        $row = $this->svc->create($list, '  Ítem '.$list.'  ');
        expect($row->name)->toBe('Ítem '.$list)->and($row->is_active)->toBeTrue();
        expect($this->svc->search($list, 'ÍTEM')->pluck('id')->all())->toBe([$row->id]);

        $this->svc->rename($list, $row->id, 'Renombrado '.$list);
        $this->svc->setActive($list, $row->id, false);
        expect($this->svc->search($list)->count())->toBe(0)
            ->and($this->svc->search($list, null, false)->count())->toBe(1);
    }
});

test('nombre duplicado en la misma lista (sin importar mayúsculas) se rechaza, también al renombrar', function () {
    $this->svc->create('medication', 'Warfarina');
    $other = $this->svc->create('medication', 'Aspirina');

    expect(fn () => $this->svc->create('medication', 'WARFARINA'))->toThrow(ValidationException::class)
        ->and(fn () => $this->svc->rename('medication', $other->id, 'warfarina'))->toThrow(ValidationException::class);
    // Otra lista puede repetir el nombre.
    expect($this->svc->create('allergy', 'Warfarina')->id)->toBeInt();
});

test('interacción: orden canónico, sin duplicar (A,B)/(B,A) ni consigo mismo', function () {
    $a = $this->svc->create('medication', 'Warfarina');
    $b = $this->svc->create('medication', 'Ibuprofeno');

    $it = $this->svc->createInteraction($b->id, $a->id, 'Riesgo de sangrado');
    expect($it->medication_a_id)->toBe(min($a->id, $b->id))->and($it->medication_b_id)->toBe(max($a->id, $b->id));

    expect(fn () => $this->svc->createInteraction($a->id, $b->id, 'otra'))->toThrow(ValidationException::class)
        ->and(fn () => $this->svc->createInteraction($a->id, $a->id, 'x'))->toThrow(ValidationException::class)
        ->and(fn () => $this->svc->createInteraction($a->id, $b->id, '   '))->toThrow(ValidationException::class);
});

test('alertas del paciente: solo cruza entradas activas y enlazadas; nunca por nombre', function () {
    $warf = $this->svc->create('medication', 'Warfarina');
    $ibu = $this->svc->create('medication', 'Ibuprofeno');
    $hta = $this->svc->create('disease', 'Hipertensión');
    $this->svc->createInteraction($warf->id, $ibu->id, 'Riesgo de sangrado');
    $this->svc->createContraindication($hta->id, $ibu->id, 'Puede subir la presión');

    $patient = Patient::factory()->create();
    // Mismo nombre que la lista pero sin enlazar: no cuenta.
    mrPatientEntry(PatientMedication::class, $patient, 'Warfarina', null);
    mrPatientEntry(PatientMedication::class, $patient, 'Ibuprofeno 400', $ibu->id);
    expect($this->svc->patientFlags($patient))->toBe([]);

    $warfEntry = mrPatientEntry(PatientMedication::class, $patient, 'Warfarina 5 mg', null);
    $this->svc->linkPatientEntry($patient, 'medication', $warfEntry->id, $warf->id);
    mrPatientEntry(PatientSystemicDisease::class, $patient, 'HTA', $hta->id);

    $flags = $this->svc->patientFlags($patient);
    expect($flags)->toHaveCount(2)
        ->and($flags[0])->toBe(['type' => 'interaction', 'risk_note' => 'Riesgo de sangrado', 'involved' => [min($warf->id, $ibu->id) === $warf->id ? 'Warfarina' : 'Ibuprofeno', min($warf->id, $ibu->id) === $warf->id ? 'Ibuprofeno' : 'Warfarina']])
        ->and($flags[1])->toBe(['type' => 'contraindication', 'risk_note' => 'Puede subir la presión', 'involved' => ['Hipertensión', 'Ibuprofeno']]);

    // Medicamento archivado o par desactivado: la alerta desaparece.
    PatientMedication::query()->whereKey($warfEntry->id)->update(['status' => 'archived']);
    expect(collect($this->svc->patientFlags($patient))->pluck('type')->all())->toBe(['contraindication']);
    $this->svc->updatePair('contraindication', ReferenceContraindication::query()->sole()->id, active: false);
    expect($this->svc->patientFlags($patient))->toBe([]);
});

test('no se enlaza a un ítem inactivo ni a una entrada de otro paciente', function () {
    $med = $this->svc->create('medication', 'Amoxicilina');
    $p1 = Patient::factory()->create();
    $p2 = Patient::factory()->create();
    $entry = mrPatientEntry(PatientMedication::class, $p2, 'Amoxicilina', null);

    expect(fn () => $this->svc->linkPatientEntry($p1, 'medication', $entry->id, $med->id))
        ->toThrow(ModelNotFoundException::class);

    $this->svc->setActive('medication', $med->id, false);
    expect(fn () => $this->svc->linkPatientEntry($p2, 'medication', $entry->id, $med->id))->toThrow(ValidationException::class);
});

test('cada clínica ve y usa solo sus listas', function () {
    $other = Clinic::query()->create(['trade_name' => 'Otra', 'portal_channels' => '[]']);
    $foreign = new ReferenceMedication(['name' => 'Ajeno', 'is_active' => true]);
    $foreign->forceFill(['clinic_id' => $other->id])->save();
    $mine = $this->svc->create('medication', 'Propio');

    expect($this->svc->search('medication')->pluck('name')->all())->toBe(['Propio'])
        ->and(fn () => $this->svc->setActive('medication', $foreign->id, false))->toThrow(ModelNotFoundException::class)
        ->and(fn () => $this->svc->createInteraction($mine->id, $foreign->id, 'x'))->toThrow(ValidationException::class)
        ->and(ReferenceInteraction::query()->count())->toBe(0);
});

test('permisos: odontólogo escribe; recepción y asistente solo leen', function () {
    $dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);
    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);

    Volt::actingAs($dentist)->test('pages.settings.medical-reference.index')->set('name', 'Látex')->call('add')->assertHasNoErrors();
    expect(ReferenceAllergy::query()->where('name', 'Látex')->exists())->toBeTrue();

    foreach ([$reception, $assistant] as $user) {
        $this->actingAs($user)->get(route('settings.medical-reference.index'))->assertOk()->assertSee('Látex');
        Volt::actingAs($user)->test('pages.settings.medical-reference.index')->set('name', 'Polen')->call('add')->assertForbidden();
    }
});

test('pantalla: pestañas, alta con duplicado y pares', function () {
    $component = Volt::test('pages.settings.medical-reference.index')
        ->call('selectTab', 'medication')
        ->set('name', 'Warfarina')->call('add')->assertHasNoErrors()
        ->set('name', 'warfarina')->call('add')->assertHasErrors('name')
        ->set('name', 'Ibuprofeno')->call('add')
        ->assertSee('2 elementos');

    $ids = ReferenceMedication::query()->orderBy('id')->pluck('id');
    $component->call('selectTab', 'interaction')
        ->set('medication_a_id', (string) $ids[0])->set('medication_b_id', (string) $ids[1])->set('risk_note', 'Sangrado')
        ->call('addInteraction')->assertHasNoErrors()->assertSee('Sangrado');
});

test('ficha del paciente: muestra la alerta y permite enlazar; sin permiso clínico no se muestra', function () {
    $warf = $this->svc->create('medication', 'Warfarina');
    $ibu = $this->svc->create('medication', 'Ibuprofeno');
    $this->svc->createInteraction($warf->id, $ibu->id, 'Riesgo de sangrado');
    $patient = Patient::factory()->create();
    mrPatientEntry(PatientMedication::class, $patient, 'Warfarina 5 mg', $warf->id);
    $entry = mrPatientEntry(PatientMedication::class, $patient, 'Ibuprofeno 400', null);

    Volt::test('medical-reference.patient-flags', ['patientId' => $patient->id])
        ->assertSee('Sin interacciones')
        ->set('picks.medication:'.$entry->id, (string) $ibu->id)
        ->call('link', 'medication', $entry->id)
        ->assertSee('Interacción')
        ->assertSee('Riesgo de sangrado');

    expect($entry->fresh()->reference_id)->toBe($ibu->id);

    $reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);
    Volt::actingAs($reception)->test('medical-reference.patient-flags', ['patientId' => $patient->id])
        ->assertDontSee('Riesgo de sangrado');

    $this->actingAs($this->admin)->get(route('patients.show', $patient))->assertOk()->assertSee('Interacciones y contraindicaciones');
});

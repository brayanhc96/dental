<?php

use App\Enums\PatientRelationshipType;
use App\Enums\UserRole;
use App\Exceptions\DomainRuleException;
use App\Models\Patient;
use App\Models\PatientSegment;
use App\Models\User;
use App\Services\PatientRelationshipsService;
use App\Services\PatientSegmentsService;
use Database\Seeders\Permissions\PatientSegmentsRelationshipsPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(PatientSegmentsRelationshipsPermissionsSeeder::class);

    $this->user = User::factory()->create()->assignRole(UserRole::Receptionist->value);
    $this->actingAs($this->user);

    $this->segments = app(PatientSegmentsService::class);
    $this->relationships = app(PatientRelationshipsService::class);
    $this->patient = Patient::factory()->create();
    $this->other = Patient::factory()->create(['clinic_id' => $this->patient->clinic_id]);
});

test('crear grupo y asignar paciente respeta nombre único por clínica', function () {
    $segment = $this->segments->create(['name' => 'VIP', 'color' => '#112233']);
    $this->segments->assign($segment, $this->patient);

    expect($this->segments->forPatient($this->patient))->toHaveCount(1)
        ->and($this->segments->members($segment)->pluck('id')->all())->toBe([$this->patient->id]);

    expect(fn () => $this->segments->create(['name' => 'VIP']))
        ->toThrow(DomainRuleException::class);

    expect(fn () => $this->segments->assign($segment, $this->patient))
        ->toThrow(DomainRuleException::class);
});

test('eliminar grupo quita vínculos en cascada', function () {
    $segment = $this->segments->create(['name' => 'Recall']);
    $this->segments->assign($segment, $this->patient);
    $this->segments->delete($segment);

    expect($this->segments->forPatient($this->patient))->toHaveCount(0);
});

test('parentesco no permite autorreferencia ni duplicar par en cualquier dirección', function () {
    $this->relationships->create($this->patient, [
        'related_patient_id' => $this->other->id,
        'relationship_type' => PatientRelationshipType::Parent->value,
    ]);

    expect(fn () => $this->relationships->create($this->patient, [
        'related_patient_id' => $this->patient->id,
        'relationship_type' => PatientRelationshipType::Child->value,
    ]))->toThrow(DomainRuleException::class);

    expect(fn () => $this->relationships->create($this->other, [
        'related_patient_id' => $this->patient->id,
        'relationship_type' => PatientRelationshipType::Child->value,
    ]))->toThrow(DomainRuleException::class);
});

test('la lista de parentescos invierte la etiqueta desde el otro paciente', function () {
    $this->relationships->create($this->patient, [
        'related_patient_id' => $this->other->id,
        'relationship_type' => PatientRelationshipType::Parent->value,
    ]);

    $fromSubject = collect($this->relationships->listForPatient($this->patient))->first();
    $fromOther = collect($this->relationships->listForPatient($this->other))->first();

    expect($fromSubject['relationship_label'])->toBe('Padre/Madre')
        ->and($fromOther['relationship_label'])->toBe('Hijo/a');
});

test('pantalla de grupos y tarjetas en ficha cargan con permiso', function () {
    PatientSegment::query()->create(['name' => 'Ortodoncia activa']);

    Volt::test('pages.patient-segments.index')
        ->assertSuccessful()
        ->assertSee('Ortodoncia activa');

    Volt::test('patients.segments-card', ['patientId' => $this->patient->id])
        ->assertSuccessful()
        ->assertSee('Sin grupos asignados');

    Volt::test('patients.relationships-card', ['patientId' => $this->patient->id])
        ->assertSuccessful()
        ->assertSee('Sin vínculos familiares');
});

test('asistente sin rol administrador conserva lectura y escritura de segmentos', function () {
    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);

    expect($assistant->can(PatientSegmentsService::READ))->toBeTrue()
        ->and($assistant->can(PatientSegmentsService::WRITE))->toBeTrue()
        ->and($assistant->can(PatientRelationshipsService::READ))->toBeTrue();
});

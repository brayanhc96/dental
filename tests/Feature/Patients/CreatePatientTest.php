<?php

use App\Actions\Patients\ArchivePatient;
use App\Actions\Patients\CreatePatient;
use App\Actions\Patients\UnarchivePatient;
use App\Enums\IdentityDocumentType;
use App\Enums\PatientStatus;
use App\Enums\UserRole;
use App\Models\Patient;
use App\Models\User;
use App\Services\SequenceService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('alta valida asigna HC correlativo y crea anamnesis', function () {
    $admin = User::query()->where('email', 'admin@consultorio.test')->first();
    $this->actingAs($admin);

    $create = app(CreatePatient::class);

    $first = $create->execute([
        'document_type' => IdentityDocumentType::Dni,
        'document_number' => '12345678',
        'first_names' => 'Ana María',
        'paternal_surname' => 'Pérez',
        'maternal_surname' => 'López',
        'birth_date' => '1990-05-10',
        'data_consent_at' => now(),
    ]);

    $second = $create->execute([
        'document_type' => IdentityDocumentType::Dni,
        'document_number' => '87654321',
        'first_names' => 'Luis',
        'paternal_surname' => 'García',
        'birth_date' => '1985-01-01',
        'data_consent_at' => now(),
    ]);

    expect($first->clinical_record_number)->toBe('HC-000001')
        ->and($second->clinical_record_number)->toBe('HC-000002')
        ->and($first->medicalHistory)->not->toBeNull()
        ->and($first->full_name)->toBe('Pérez López, Ana María')
        ->and($first->is_minor)->toBeFalse();
});

test('documento duplicado lanza validacion con HC', function () {
    $admin = User::query()->where('email', 'admin@consultorio.test')->first();
    $this->actingAs($admin);
    $create = app(CreatePatient::class);

    $create->execute([
        'document_type' => IdentityDocumentType::Dni,
        'document_number' => '11223344',
        'first_names' => 'Rosa',
        'paternal_surname' => 'Díaz',
        'birth_date' => '1992-02-02',
        'data_consent_at' => now(),
    ]);

    expect(fn () => $create->execute([
        'document_type' => IdentityDocumentType::Dni,
        'document_number' => '11223344',
        'first_names' => 'Otra',
        'paternal_surname' => 'Persona',
        'birth_date' => '1993-03-03',
        'data_consent_at' => now(),
    ]))->toThrow(ValidationException::class);
});

test('archivar y desarchivar cambia estado', function () {
    $admin = User::query()->where('email', 'admin@consultorio.test')->first();
    $this->actingAs($admin);

    $patient = app(CreatePatient::class)->execute([
        'document_type' => IdentityDocumentType::Dni,
        'document_number' => '55667788',
        'first_names' => 'Carla',
        'paternal_surname' => 'Ruiz',
        'birth_date' => '1991-01-01',
        'data_consent_at' => now(),
    ]);

    $archived = app(ArchivePatient::class)->execute($patient, $admin);
    expect($archived->status)->toBe(PatientStatus::Archived)
        ->and($archived->archived_at)->not->toBeNull();

    $active = app(UnarchivePatient::class)->execute($archived, $admin);
    expect($active->status)->toBe(PatientStatus::Active)
        ->and($active->archived_at)->toBeNull();
});

test('policy respeta permisos de pacientes y clinica', function () {
    $receptionist = User::factory()->create();
    $receptionist->assignRole(UserRole::Receptionist);

    $assistant = User::factory()->create(['email' => 'asistente@consultorio.test']);
    $assistant->assignRole(UserRole::Assistant);

    $patient = Patient::factory()->create();

    expect($receptionist->can('create', Patient::class))->toBeTrue()
        ->and($receptionist->can('viewClinical', $patient))->toBeFalse()
        ->and($assistant->can('create', Patient::class))->toBeFalse()
        ->and($assistant->can('view', $patient))->toBeTrue()
        ->and($assistant->can('viewClinical', $patient))->toBeFalse() // Oleada 4 / PASO A: solo odontólogo y admin
        ->and($assistant->can('viewAlerts', $patient))->toBeTrue()
        ->and($receptionist->can('viewAlerts', $patient))->toBeTrue();
});

test('SequenceService no reutiliza numeros en la misma clinica', function () {
    $seq = app(SequenceService::class);

    expect($seq->next('clinical_record', 1))->toBe(1)
        ->and($seq->next('clinical_record', 1))->toBe(2)
        ->and($seq->clinicalRecord(1))->toBe('HC-000001')
        ->and($seq->yearly('PT', 2026, 3))->toBe('PT-2026-0003');
});

test('alertas medicas y denticion sugerida', function () {
    $admin = User::query()->where('email', 'admin@consultorio.test')->first();
    $this->actingAs($admin);

    $patient = app(CreatePatient::class)->execute(
        [
            'document_type' => IdentityDocumentType::Dni,
            'document_number' => '99887766',
            'first_names' => 'Nina',
            'paternal_surname' => 'Torres',
            'birth_date' => now()->subYears(8)->toDateString(),
            'guardian_name' => 'Mamá Torres',
            'data_consent_at' => now(),
        ],
        [
            'has_allergies' => true,
            'allergies' => 'Penicilina',
            'takes_anticoagulants' => true,
            'conditions' => ['diabetes'],
        ],
    );

    expect($patient->suggestedDentition())->toBe('mixed')
        ->and($patient->is_minor)->toBeTrue()
        ->and($patient->medicalAlerts())->toContain('Alergias: Penicilina')
        ->and($patient->medicalAlerts())->toContain('Anticoagulantes')
        ->and($patient->medicalAlerts())->toContain('Diabetes');
});

<?php

use App\Enums\ImportJobStatus;
use App\Enums\UserRole;
use App\Models\ImportJob;
use App\Models\Patient;
use App\Models\User;
use Database\Seeders\Permissions\MigrationImportPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(MigrationImportPermissionsSeeder::class);

    $this->admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->actingAs($this->admin);
});

function patientImportCsv(string $content): UploadedFile
{
    return UploadedFile::fake()->createWithContent('pacientes.csv', $content);
}

test('importa pacientes tras subir validar y confirmar', function () {
    $csv = "nombres;apellido paterno;fecha de nacimiento;dni\n"
        ."Carlos;García López;15/06/1985;45678912\n";

    Volt::test('pages.migration-import.index')
        ->set('file', patientImportCsv($csv))
        ->call('upload')
        ->assertHasNoErrors()
        ->assertSet('jobId', fn (?int $id) => $id !== null)
        ->assertSee('Listos para importar')
        ->call('confirm')
        ->assertSee('Se importó 1 paciente');

    $patient = Patient::query()->where('document_number', '45678912')->sole();
    expect($patient->first_names)->toBe('Carlos')
        ->and($patient->clinic_id)->toBe($this->admin->clinic_id);

    $job = ImportJob::query()->latest('id')->first();
    expect($job)->not->toBeNull()
        ->and($job->status)->toBe(ImportJobStatus::Completed)
        ->and($job->created_count)->toBe(1);
});

test('omite documentos que ya existen en la clínica', function () {
    Patient::factory()->create([
        'clinic_id' => $this->admin->clinic_id,
        'document_number' => '11223344',
        'document_type' => 'dni',
    ]);

    $csv = "nombres;apellido paterno;fecha de nacimiento;dni\n"
        ."Nuevo;Apellido;01/01/1990;99887766\n"
        ."Duplicado;Caso;02/02/1991;11223344\n";

    Volt::test('pages.migration-import.index')
        ->set('file', patientImportCsv($csv))
        ->call('upload')
        ->assertSee('Ya existen (se omiten)')
        ->call('confirm');

    expect(Patient::query()->where('document_number', '99887766')->exists())->toBeTrue()
        ->and(Patient::query()->where('document_number', '11223344')->count())->toBe(1);
});

test('importar pacientes exige permisos de escritura y ejecución', function () {
    $viewer = User::factory()->create()->givePermissionTo('migration_import.job.read');
    $this->actingAs($viewer);

    Volt::test('pages.migration-import.index')
        ->set('file', patientImportCsv("nombres;apellido paterno;fecha de nacimiento\nA;B;01/01/1990\n"))
        ->call('upload')
        ->assertForbidden();
});

test('rechaza csv sin columnas obligatorias', function () {
    Volt::test('pages.migration-import.index')
        ->set('file', patientImportCsv("documento;dni\n123\n"))
        ->call('upload')
        ->assertSee('Faltan columnas obligatorias');

    expect(ImportJob::query()->where('status', ImportJobStatus::Failed)->exists())->toBeTrue();
});

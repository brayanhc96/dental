<?php

use App\Enums\ImportJobStatus;
use App\Enums\UserRole;
use App\Models\Clinic;
use App\Models\ImportJob;
use App\Models\Patient;
use App\Models\User;
use App\Services\Import\PatientImportService;
use Database\Seeders\Permissions\MigrationImportPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;

/*
 * Reglas de migration_import (2026-12-04, sesión Claude): validación por fila, duplicados dentro del archivo,
 * Excel real, aislamiento por clínica, cancelar y borrado de la planilla tras importar (Ley 29733).
 */

beforeEach(function () {
    Storage::fake('local');

    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(MigrationImportPermissionsSeeder::class);

    $this->admin = User::factory()->create()->assignRole(UserRole::Admin->value);
    $this->actingAs($this->admin);
});

function rulesImportCsv(string $content): UploadedFile
{
    return UploadedFile::fake()->createWithContent('pacientes.csv', $content);
}

/** Arma un .xlsx mínimo (una hoja, textos en línea y números) para probar el lector sin librerías. */
function rulesImportXlsx(array $rows): UploadedFile
{
    $xmlRows = '';
    foreach ($rows as $r => $cells) {
        $line = $r + 1;
        $xmlRows .= '<row r="'.$line.'">';
        foreach (array_values($cells) as $c => $value) {
            $ref = chr(65 + $c).$line;
            $xmlRows .= is_int($value)
                ? '<c r="'.$ref.'"><v>'.$value.'</v></c>'
                : '<c r="'.$ref.'" t="inlineStr"><is><t>'.htmlspecialchars($value, ENT_XML1).'</t></is></c>';
        }
        $xmlRows .= '</row>';
    }

    $path = tempnam(sys_get_temp_dir(), 'xlsx');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8"?>'
        .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$xmlRows.'</sheetData></worksheet>');
    $zip->close();

    return UploadedFile::fake()->createWithContent('pacientes.xlsx', (string) file_get_contents($path));
}

test('las filas inválidas se cuentan como error, se listan y no se importan', function () {
    $csv = "nombres;apellido paterno;fecha de nacimiento;tipo documento;documento;apoderado\n"
        ."Ana;Quispe;10/03/1980;DNI;12345678;\n"
        ."Luis;Mamani;10/03/1980;DNI;1234;\n"
        ."Niño;Torres;01/01/2020;DNI;87654321;\n";

    Volt::test('pages.migration-import.index')
        ->set('file', rulesImportCsv($csv))
        ->call('upload')
        ->assertSee('El DNI debe tener exactamente 8 dígitos.')
        ->assertSee('Un menor de 18 años necesita apoderado.')
        ->call('confirm');

    $job = ImportJob::query()->latest('id')->sole();
    expect($job->status)->toBe(ImportJobStatus::Completed)
        ->and($job->total_rows)->toBe(3)
        ->and($job->valid_rows)->toBe(1)
        ->and($job->error_rows)->toBe(2)
        ->and($job->created_count)->toBe(1)
        ->and(Patient::query()->count())->toBe(1);
});

test('un documento repetido dentro del mismo archivo se importa una sola vez', function () {
    $csv = "nombres;apellido paterno;fecha de nacimiento;dni\n"
        ."Rosa;Huamán;05/05/1975;44556677\n"
        ."Rosa María;Huamán;05/05/1975;44556677\n";

    Volt::test('pages.migration-import.index')
        ->set('file', rulesImportCsv($csv))
        ->call('upload')
        ->assertSee('ya aparece en la fila 2 del archivo')
        ->call('confirm');

    expect(Patient::query()->where('document_number', '44556677')->count())->toBe(1);
});

test('importa desde Excel con fecha como número de serie y DNI con cero inicial', function () {
    $file = rulesImportXlsx([
        ['Nombres', 'Apellido paterno', 'Fecha de nacimiento', 'DNI', 'Celular'],
        ['Jorge', 'Ccori', 32874, '01234567', '987654321'],
    ]);

    Volt::test('pages.migration-import.index')
        ->set('file', $file)
        ->call('upload')
        ->assertHasNoErrors()
        ->call('confirm');

    $patient = Patient::query()->where('document_number', '01234567')->sole();
    expect($patient->birth_date->toDateString())->toBe('1990-01-01')
        ->and($patient->phone_e164)->toBe('+51987654321');
});

test('la planilla se borra después de importar y el trabajo no se puede repetir', function () {
    Volt::test('pages.migration-import.index')
        ->set('file', rulesImportCsv("nombres;apellido paterno;fecha de nacimiento\nEva;Rojas;01/01/1990\n"))
        ->call('upload')
        ->call('confirm');

    $job = ImportJob::query()->latest('id')->sole();
    expect($job->file_path)->toBeNull()
        ->and(Storage::disk('local')->allFiles('imports'))->toBe([]);

    expect(fn () => app(PatientImportService::class)->execute($job, $this->admin))
        ->toThrow(RuntimeException::class);
    expect(Patient::query()->count())->toBe(1);
});

test('cancelar descarta el archivo sin crear pacientes', function () {
    Volt::test('pages.migration-import.index')
        ->set('file', rulesImportCsv("nombres;apellido paterno;fecha de nacimiento\nEva;Rojas;01/01/1990\n"))
        ->call('upload')
        ->call('cancel')
        ->assertSet('jobId', null);

    $job = ImportJob::query()->latest('id')->sole();
    expect($job->status)->toBe(ImportJobStatus::Failed)
        ->and($job->error)->toBe('Importación cancelada.')
        ->and($job->file_path)->toBeNull()
        ->and(Patient::query()->count())->toBe(0);
});

test('no se ven importaciones de otra clínica', function () {
    $other = Clinic::query()->create(['trade_name' => 'Remota']);
    $foreign = ImportJob::query()->withoutGlobalScopes()->forceCreate([
        'clinic_id' => $other->id,
        'entity_type' => 'patients',
        'status' => ImportJobStatus::Completed,
        'original_filename' => 'ajeno.csv',
    ]);

    $component = Volt::test('pages.migration-import.index')->assertDontSee('ajeno.csv');

    expect(fn () => $component->call('show', $foreign->id))
        ->toThrow(ModelNotFoundException::class);
});

test('sin tipo de documento, un número que no tiene 8 dígitos pide indicar el tipo', function () {
    Volt::test('pages.migration-import.index')
        ->set('file', rulesImportCsv("nombres;apellido paterno;fecha de nacimiento;documento\nLuis;Mamani;10/03/1980;1234\n"))
        ->call('upload')
        ->assertSee('Indica el tipo de documento');

    expect(ImportJob::query()->latest('id')->sole()->valid_rows)->toBe(0);
});

test('solo el administrador entra a importar pacientes', function (UserRole $role) {
    $this->actingAs(User::factory()->create()->assignRole($role->value));

    $this->get(route('migration-import.index'))->assertForbidden();
})->with([UserRole::Dentist, UserRole::Receptionist, UserRole::Assistant]);

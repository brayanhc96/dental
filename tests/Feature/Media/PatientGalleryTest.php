<?php

use App\Enums\UserRole;
use App\Models\Patient;
use App\Models\PatientFile;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Storage::fake('local');

    $this->patient = Patient::factory()->create();
    $this->dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);
    $this->reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);
});

function storedFile(object $test, string $name = 'radiografia.jpg'): PatientFile
{
    $path = 'patients/'.$test->patient->id.'/files/'.$name;
    Storage::disk('local')->put($path, 'contenido de prueba');

    $file = (new PatientFile)->forceFill([
        'clinic_id' => 1,
        'patient_id' => $test->patient->id,
        'category' => 'radiograph_periapical',
        'disk' => 'local',
        'path' => $path,
        'original_name' => $name,
        'mime' => 'image/jpeg',
        'size_bytes' => 18,
        'uploaded_by' => $test->dentist->id,
    ]);
    $file->save();

    return $file;
}

test('el odontólogo sube una imagen válida a la ficha del paciente', function () {
    $this->actingAs($this->dentist);

    Volt::test('patients.gallery', ['patientId' => $this->patient->id])
        ->set('pendingUploads', [UploadedFile::fake()->image('frente.jpg', 400, 300)])
        ->set('category', 'photo_extraoral')
        ->set('teeth', '16, 17')
        ->call('upload')
        ->assertHasNoErrors()
        ->assertSee('frente.jpg');

    $saved = PatientFile::query()->where('patient_id', $this->patient->id)->firstOrFail();
    expect($saved->category->value)->toBe('photo_extraoral')
        ->and($saved->disk)->toBe('local')
        ->and($saved->path)->toStartWith('patients/'.$this->patient->id.'/files/')
        ->and($saved->teeth)->toBe([16, 17])
        ->and($saved->uploaded_by)->toBe($this->dentist->id);

    Storage::disk('local')->assertExists($saved->path);
});

test('permite subir varios archivos en un solo envío', function () {
    $this->actingAs($this->dentist);

    Volt::test('patients.gallery', ['patientId' => $this->patient->id])
        ->set('pendingUploads', [
            UploadedFile::fake()->image('uno.jpg'),
            UploadedFile::fake()->image('dos.jpg'),
        ])
        ->set('category', 'radiograph_panoramic')
        ->call('upload')
        ->assertHasNoErrors();

    expect(PatientFile::query()->where('patient_id', $this->patient->id)->count())->toBe(2);
});

test('rechaza archivos fuera de los tipos permitidos o de más de 10 MB', function () {
    $this->actingAs($this->dentist);

    Volt::test('patients.gallery', ['patientId' => $this->patient->id])
        ->set('pendingUploads', [UploadedFile::fake()->create('script.exe', 10)])
        ->call('upload')
        ->assertHasErrors(['pendingUploads.0']);

    Volt::test('patients.gallery', ['patientId' => $this->patient->id])
        ->set('pendingUploads', [UploadedFile::fake()->create('grande.pdf', 11000, 'application/pdf')])
        ->call('upload')
        ->assertHasErrors(['pendingUploads.0']);

    expect(PatientFile::query()->count())->toBe(0);
});

test('la recepción y la asistente no tienen permiso clínico sobre la galería', function () {
    $file = storedFile($this);

    foreach ([$this->reception, $this->assistant] as $user) {
        expect($user->can('viewClinical', $this->patient))->toBeFalse();

        $this->actingAs($user)
            ->get(route('patients.files.download', [$this->patient, $file]))
            ->assertForbidden();
    }
});

test('el odontólogo lista, previsualiza y descarga los archivos del paciente', function () {
    $file = storedFile($this);
    $this->actingAs($this->dentist);

    Volt::test('patients.gallery', ['patientId' => $this->patient->id])
        ->assertSee('radiografia.jpg');

    $this->get(route('patients.files.preview', [$this->patient, $file]))->assertOk();
    $this->get(route('patients.files.download', [$this->patient, $file]))->assertOk();
});

test('el odontólogo puede eliminar un archivo con permiso patient_files.delete', function () {
    $file = storedFile($this);
    $this->actingAs($this->dentist);

    Volt::test('patients.gallery', ['patientId' => $this->patient->id])
        ->call('deleteFile', $file->id)
        ->assertHasNoErrors();

    expect(PatientFile::withTrashed()->find($file->id)?->trashed())->toBeTrue();
    Storage::disk('local')->assertMissing($file->path);
});

test('no se descarga un archivo que pertenece a otro paciente', function () {
    $file = storedFile($this);
    $other = Patient::factory()->create();
    $this->actingAs($this->dentist);

    $this->get(route('patients.files.download', [$other, $file]))->assertNotFound();
});

test('invitado no accede a la descarga de archivos', function () {
    $file = storedFile($this);

    $this->get(route('patients.files.download', [$this->patient, $file]))->assertRedirect();
});

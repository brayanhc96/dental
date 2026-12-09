<?php

use App\Enums\FileCategory;
use App\Enums\UserRole;
use App\Models\Patient;
use App\Models\PatientFile;
use App\Models\User;
use App\Services\MediaService;
use App\Services\MediaThumbnailService;
use App\Support\Media\JpegExif;
use Database\Seeders\Permissions\MediaPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Volt\Volt;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(MediaPermissionsSeeder::class);
    Storage::fake('local');

    $this->patient = Patient::factory()->create();
    $this->dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);
    $this->assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);
});

/** JPEG real (GD) de $w×$h; con $exifDate añade un bloque EXIF con DateTimeOriginal. */
function mediaJpeg(int $w = 800, int $h = 600, ?string $exifDate = null): string
{
    $img = imagecreatetruecolor($w, $h);
    imagefill($img, 0, 0, imagecolorallocate($img, 20, 120, 110));
    ob_start();
    imagejpeg($img);
    $jpeg = (string) ob_get_clean();

    if ($exifDate === null) {
        return $jpeg;
    }

    // TIFF little-endian: IFD0 con puntero a Exif IFD, y en ella DateTimeOriginal (ASCII, 20 bytes).
    $ascii = $exifDate."\0";
    $tiff = 'II'.pack('v', 42).pack('V', 8);
    $tiff .= pack('v', 1).pack('vvVV', 0x8769, 4, 1, 26).pack('V', 0);             // IFD0 (8..25)
    $tiff .= pack('v', 1).pack('vvVV', 0x9003, 2, strlen($ascii), 44).pack('V', 0); // Exif IFD (26..43)
    $tiff .= $ascii;                                                                   // valor (44..)
    $payload = "Exif\0\0".$tiff;
    $app1 = "\xFF\xE1".pack('n', strlen($payload) + 2).$payload;

    return substr($jpeg, 0, 2).$app1.substr($jpeg, 2);
}

function mediaFile(object $test, array $attrs = [], ?Patient $patient = null): PatientFile
{
    $patient ??= $test->patient;
    $path = 'patients/'.$patient->id.'/files/'.uniqid('m', true).'.jpg';
    Storage::disk('local')->put($path, mediaJpeg(300, 200));

    $file = (new PatientFile)->forceFill(array_merge([
        'clinic_id' => 1,
        'patient_id' => $patient->id,
        'category' => 'photo',
        'media_category' => 'intraoral',
        'media_subtype' => 'frontal',
        'disk' => 'local',
        'path' => $path,
        'original_name' => 'foto.jpg',
        'mime' => 'image/jpeg',
        'size_bytes' => 1000,
        'uploaded_by' => $test->dentist->id,
    ], $attrs));
    $file->save();

    return $file;
}

// ── Taxonomía ───────────────────────────────────────────────────────────

test('la clasificación sigue las reglas de foto, radiografía y documento', function () {
    $media = app(MediaService::class);

    expect($media->classify(FileCategory::Photo, 'extraoral', 'smile'))
        ->toBe(['media_category' => 'extraoral', 'media_subtype' => 'smile'])
        ->and($media->classify(FileCategory::Radiograph, null, 'panoramic'))
        ->toBe(['media_category' => 'xray', 'media_subtype' => 'panoramic'])
        ->and($media->classify(FileCategory::Document, 'intraoral', 'frontal'))
        ->toBe(['media_category' => null, 'media_subtype' => null]);

    expect(fn () => $media->classify(FileCategory::Photo, null, null))->toThrow(ValidationException::class);
    expect(fn () => $media->classify(FileCategory::Photo, 'xray', null))->toThrow(ValidationException::class);
    expect(fn () => $media->classify(FileCategory::Photo, 'intraoral', 'panoramic'))->toThrow(ValidationException::class);
    expect(fn () => $media->classify(FileCategory::Radiograph, 'intraoral', null))->toThrow(ValidationException::class);
});

// ── Subida, miniaturas y EXIF ───────────────────────────────────────────

test('al subir una foto se clasifica, toma el título del archivo y genera miniatura y tamaño medio', function () {
    $this->actingAs($this->dentist);

    Volt::test('patients.gallery', ['patientId' => $this->patient->id])
        ->set('file', UploadedFile::fake()->createWithContent('sonrisa-final.jpg', mediaJpeg(2000, 1500)))
        ->set('category', 'photo')
        ->set('mediaCategory', 'extraoral')
        ->set('mediaSubtype', 'smile')
        ->set('tags', 'Resina, control, resina')
        ->call('upload')
        ->assertHasNoErrors()
        ->assertSee('sonrisa-final');

    $saved = PatientFile::query()->firstOrFail();
    expect($saved->title)->toBe('sonrisa-final')
        ->and($saved->media_category->value)->toBe('extraoral')
        ->and($saved->media_subtype)->toBe('smile')
        ->and($saved->tags)->toBe(['resina', 'control'])
        ->and($saved->thumb_path)->toBe($saved->path.MediaThumbnailService::THUMB_SUFFIX)
        ->and($saved->medium_path)->toBe($saved->path.MediaThumbnailService::MEDIUM_SUFFIX);

    $thumb = getimagesizefromstring(Storage::disk('local')->get($saved->thumb_path));
    $medium = getimagesizefromstring(Storage::disk('local')->get($saved->medium_path));
    expect([$thumb[0], $thumb[1]])->toBe([256, 192])
        ->and([$medium[0], $medium[1]])->toBe([1024, 768])
        ->and($thumb['mime'])->toBe('image/jpeg');
});

test('una radiografía queda siempre en la categoría Radiografía', function () {
    $this->actingAs($this->dentist);

    Volt::test('patients.gallery', ['patientId' => $this->patient->id])
        ->set('file', UploadedFile::fake()->createWithContent('pano.jpg', mediaJpeg(400, 200)))
        ->set('category', 'radiograph')
        ->assertSet('mediaCategory', 'xray')
        ->set('mediaSubtype', 'panoramic')
        ->call('upload')
        ->assertHasNoErrors();

    $saved = PatientFile::query()->firstOrFail();
    expect($saved->category)->toBe(FileCategory::Radiograph)
        ->and($saved->media_category->value)->toBe('xray')
        ->and($saved->media_subtype)->toBe('panoramic');
});

test('la vista debe pertenecer a la categoría elegida', function () {
    $this->actingAs($this->dentist);

    Volt::test('patients.gallery', ['patientId' => $this->patient->id])
        ->set('file', UploadedFile::fake()->createWithContent('a.jpg', mediaJpeg(100, 100)))
        ->set('category', 'photo')
        ->set('mediaCategory', 'intraoral')
        ->set('mediaSubtype', 'panoramic')
        ->call('upload')
        ->assertHasErrors(['mediaSubtype']);

    expect(PatientFile::query()->count())->toBe(0);
});

test('si no se indica fecha se toma la de captura del EXIF', function () {
    $bytes = mediaJpeg(320, 240, '2026:03:15 10:20:30');
    expect(JpegExif::fromBytes($bytes)?->capturedAt()?->format('Y-m-d H:i:s'))->toBe('2026-03-15 10:20:30')
        ->and(JpegExif::fromBytes('no es imagen'))->toBeNull();

    $this->actingAs($this->dentist);
    Volt::test('patients.gallery', ['patientId' => $this->patient->id])
        ->set('file', UploadedFile::fake()->createWithContent('exif.jpg', $bytes))
        ->set('category', 'photo')
        ->call('upload')
        ->assertHasNoErrors();

    expect(PatientFile::query()->firstOrFail()->taken_on?->format('Y-m-d'))->toBe('2026-03-15');
});

test('un PDF no genera miniatura y un documento guarda su tipo administrativo', function () {
    $this->actingAs($this->dentist);

    Volt::test('patients.gallery', ['patientId' => $this->patient->id])
        ->set('file', UploadedFile::fake()->create('consentimiento.pdf', 20, 'application/pdf'))
        ->set('category', 'document')
        ->set('documentType', 'consent')
        ->call('upload')
        ->assertHasNoErrors()
        ->assertSee('consentimiento.pdf');

    $saved = PatientFile::query()->firstOrFail();
    expect($saved->category)->toBe(FileCategory::Consent)
        ->and($saved->document_type?->value)->toBe('consent')
        ->and($saved->media_category)->toBeNull()
        ->and($saved->thumb_path)->toBeNull();
});

// ── Filtros ─────────────────────────────────────────────────────────────

test('la galería filtra por categoría, vista, fechas, pareja y etiqueta', function () {
    $a = mediaFile($this, ['title' => 'Intra frontal', 'taken_on' => '2026-01-10', 'tags' => ['resina']]);
    $b = mediaFile($this, ['title' => 'Intra oclusal', 'media_subtype' => 'occlusal_upper', 'taken_on' => '2026-02-10']);
    $c = mediaFile($this, ['title' => 'Panoramica', 'category' => 'radiograph', 'media_category' => 'xray', 'media_subtype' => 'panoramic', 'taken_on' => '2026-03-10']);
    mediaFile($this, ['title' => 'Documento PDF', 'category' => 'document', 'media_category' => null, 'media_subtype' => null, 'mime' => 'application/pdf']);
    app(MediaService::class)->pair($a, $c);

    $this->actingAs($this->dentist);
    $ids = fn ($component) => $component->viewData('gallery')->pluck('id')->all();

    $component = Volt::test('patients.gallery', ['patientId' => $this->patient->id]);
    expect($ids($component))->toBe([$c->id, $b->id, $a->id]); // más reciente primero; el PDF va a Documentos
    expect($component->viewData('documents')->pluck('title')->all())->toBe(['Documento PDF']);

    expect($ids($component->set('filterCategory', 'intraoral')))->toBe([$b->id, $a->id]);
    expect($ids($component->set('filterSubtype', 'occlusal_upper')))->toBe([$b->id]);
    expect($ids($component->call('clearFilters')->set('filterFrom', '2026-02-01')->set('filterTo', '2026-02-28')))->toBe([$b->id]);
    expect($ids($component->call('clearFilters')->set('filterPair', 'paired')))->toBe([$c->id, $a->id]);
    expect($ids($component->set('filterPair', 'unpaired')))->toBe([$b->id]);
    expect($ids($component->call('clearFilters')->set('filterTag', 'Resina')))->toBe([$a->id]);
    $component->call('clearFilters')->assertSee('Mostrando 3 de 3');
});

// ── Pareja antes/después ────────────────────────────────────────────────

test('emparejar es bidireccional y re-emparejar libera la pareja anterior', function () {
    $media = app(MediaService::class);
    $a = mediaFile($this);
    $b = mediaFile($this);
    $c = mediaFile($this);

    $media->pair($a, $b);
    expect($a->fresh()->paired_file_id)->toBe($b->id)
        ->and($b->fresh()->paired_file_id)->toBe($a->id);

    $media->pair($a->fresh(), $c);
    expect($a->fresh()->paired_file_id)->toBe($c->id)
        ->and($c->fresh()->paired_file_id)->toBe($a->id)
        ->and($b->fresh()->paired_file_id)->toBeNull();

    $media->unpair($c->fresh());
    expect($a->fresh()->paired_file_id)->toBeNull()
        ->and($c->fresh()->paired_file_id)->toBeNull();
});

test('no se empareja consigo misma, con otro paciente ni con un documento', function () {
    $media = app(MediaService::class);
    $a = mediaFile($this);
    $other = mediaFile($this, [], Patient::factory()->create());
    $doc = mediaFile($this, ['category' => 'document', 'media_category' => null, 'media_subtype' => null]);

    expect(fn () => $media->pair($a, $a))->toThrow(ValidationException::class);
    expect(fn () => $media->pair($a, $other))->toThrow(ValidationException::class);
    expect(fn () => $media->pair($a, $doc))->toThrow(ValidationException::class);
    expect($a->fresh()->paired_file_id)->toBeNull();
});

test('desde el visor se empareja, se compara y se quita la pareja', function () {
    $antes = mediaFile($this, ['title' => 'Antes', 'taken_on' => '2026-01-01']);
    $despues = mediaFile($this, ['title' => 'Despues', 'taken_on' => '2026-06-01']);
    $this->actingAs($this->dentist);

    $component = Volt::test('patients.gallery', ['patientId' => $this->patient->id])
        ->call('openViewer', $despues->id)
        ->call('startPairing')
        ->assertSee('Elige la imagen que forma pareja')
        ->call('pairWith', $antes->id)
        ->assertSet('comparing', true)
        ->assertSee('Salir de la comparación');

    expect($despues->fresh()->paired_file_id)->toBe($antes->id);

    $component->call('unpair')->assertSet('comparing', false);
    expect($antes->fresh()->paired_file_id)->toBeNull();
});

test('el visor avanza y retrocede en el orden de la galería', function () {
    $a = mediaFile($this, ['taken_on' => '2026-01-01']);
    $b = mediaFile($this, ['taken_on' => '2026-02-01']);
    $this->actingAs($this->dentist);

    Volt::test('patients.gallery', ['patientId' => $this->patient->id])
        ->call('openViewer', $b->id)
        ->call('step', 1)->assertSet('viewerId', $a->id)
        ->call('step', 1)->assertSet('viewerId', $a->id) // último: se queda
        ->call('step', -1)->assertSet('viewerId', $b->id)
        ->call('closeViewer')->assertSet('viewerId', null);
});

test('no se abre en el visor un archivo de otro paciente', function () {
    $other = mediaFile($this, [], Patient::factory()->create());
    $this->actingAs($this->dentist);

    expect(fn () => Volt::test('patients.gallery', ['patientId' => $this->patient->id])->call('openViewer', $other->id))
        ->toThrow(ModelNotFoundException::class);
});

// ── Edición y archivado ─────────────────────────────────────────────────

test('el odontólogo edita título, categoría, vista, fecha, piezas y etiquetas', function () {
    $file = mediaFile($this);
    $this->actingAs($this->dentist);

    Volt::test('patients.gallery', ['patientId' => $this->patient->id])
        ->call('openViewer', $file->id)
        ->call('startEdit', $file->id)
        ->assertSet('viewerId', null) // el visor se cierra para no tapar el diálogo
        ->assertSet('editCategory', 'intraoral')
        ->set('editTitle', 'Control 3 meses')
        ->set('editCategory', 'clinical')
        ->assertSet('editSubtype', '')
        ->set('editSubtype', 'progress')
        ->set('editTakenOn', '2026-05-02')
        ->set('editTeeth', '11, 21')
        ->set('editTags', 'ortodoncia')
        ->call('saveEdit')
        ->assertHasNoErrors()
        ->assertSet('editingId', null);

    $file->refresh();
    expect($file->title)->toBe('Control 3 meses')
        ->and($file->media_category->value)->toBe('clinical')
        ->and($file->media_subtype)->toBe('progress')
        ->and($file->taken_on->format('Y-m-d'))->toBe('2026-05-02')
        ->and($file->teeth)->toBe([11, 21])
        ->and($file->tags)->toBe(['ortodoncia']);
});

test('editar con una vista de otra categoría muestra error y no guarda', function () {
    $file = mediaFile($this);
    $this->actingAs($this->dentist);

    Volt::test('patients.gallery', ['patientId' => $this->patient->id])
        ->call('startEdit', $file->id)
        ->set('editSubtype', 'panoramic')
        ->call('saveEdit')
        ->assertHasErrors(['editSubtype']);

    expect($file->fresh()->media_subtype)->toBe('frontal');
});

test('archivar oculta el archivo, lo conserva y libera su pareja', function () {
    $a = mediaFile($this, ['title' => 'Para archivar']);
    $b = mediaFile($this);
    app(MediaService::class)->pair($a, $b);
    $this->actingAs($this->dentist);

    Volt::test('patients.gallery', ['patientId' => $this->patient->id])
        ->call('archive', $a->id)
        ->assertDontSee('Para archivar');

    expect(PatientFile::query()->find($a->id))->toBeNull()
        ->and(PatientFile::withTrashed()->find($a->id)?->trashed())->toBeTrue()
        ->and($b->fresh()->paired_file_id)->toBeNull();
    Storage::disk('local')->assertExists($a->path);
});

test('sin media.documents.write no se edita, empareja ni archiva', function () {
    $file = mediaFile($this);
    $this->dentist->revokePermissionTo('media.documents.write');
    $this->dentist->roles->first()->revokePermissionTo('media.documents.write');
    $this->actingAs($this->dentist->fresh());

    Volt::test('patients.gallery', ['patientId' => $this->patient->id])->call('archive', $file->id)->assertForbidden();
    Volt::test('patients.gallery', ['patientId' => $this->patient->id])->call('startEdit', $file->id)->assertForbidden();
    expect($file->fresh())->not->toBeNull();
});

// ── Visor en línea y miniaturas ─────────────────────────────────────────

test('la miniatura se sirve en línea y sin miniatura se usa el original', function () {
    $this->actingAs($this->dentist);
    $file = mediaFile($this);

    $this->get(route('patients.files.show', [$this->patient, $file]).'?variant=thumb')
        ->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg')
        ->assertHeader('Content-Disposition', 'inline; filename=foto.jpg');

    $written = app(MediaThumbnailService::class)->generate('local', $file->path, 'image/jpeg');
    $file->forceFill(['thumb_path' => $written['thumb'], 'medium_path' => $written['medium']])->save();

    $response = $this->get(route('patients.files.show', [$this->patient, $file]).'?variant=thumb')->assertOk();
    expect($response->streamedContent())->toBe(Storage::disk('local')->get($written['thumb']));
});

test('el visor en línea respeta paciente y permisos', function () {
    $file = mediaFile($this);
    $other = Patient::factory()->create();

    $this->actingAs($this->dentist)->get(route('patients.files.show', [$other, $file]))->assertNotFound();

    foreach ([$this->reception, $this->assistant] as $user) {
        $this->actingAs($user)->get(route('patients.files.show', [$this->patient, $file]))->assertForbidden();
    }

    auth()->logout();
    $this->get(route('patients.files.show', [$this->patient, $file]))->assertRedirect();
});

test('el seeder del módulo da los permisos solo a admin y odontólogo', function () {
    expect($this->dentist->can('media.documents.read'))->toBeTrue()
        ->and($this->dentist->can('media.documents.write'))->toBeTrue()
        ->and($this->reception->can('media.documents.read'))->toBeFalse()
        ->and($this->assistant->can('media.documents.write'))->toBeFalse();

    $this->seed(MediaPermissionsSeeder::class); // idempotente
    expect(Permission::query()->where('name', 'like', 'media.%')->count())->toBe(2);
});

// ── Correcciones tras revisión de código ────────────────────────────────

test('un PDF no se acepta como foto o radiografía', function () {
    $this->actingAs($this->dentist);

    Volt::test('patients.gallery', ['patientId' => $this->patient->id])
        ->set('file', UploadedFile::fake()->create('placa.pdf', 20, 'application/pdf'))
        ->set('category', 'radiograph')
        ->call('upload')
        ->assertHasErrors(['file']);

    expect(PatientFile::query()->count())->toBe(0);
});

test('una fecha EXIF imposible se descarta', function () {
    expect(JpegExif::fromBytes(mediaJpeg(50, 50, '2023:13:40 25:00:00'))?->capturedAt())->toBeNull();
});

test('si la miniatura no está en disco se sirve el original y sin caché', function () {
    $file = mediaFile($this, ['thumb_path' => 'no-existe.thumb.jpg']);
    $this->actingAs($this->dentist);

    $response = $this->get(route('patients.files.show', [$this->patient, $file]).'?variant=thumb')->assertOk();
    expect($response->streamedContent())->toBe(Storage::disk('local')->get($file->path))
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');
});

test('filtros de fecha inválidos se vacían y el límite no se cambia desde el navegador', function () {
    $this->actingAs($this->dentist);

    Volt::test('patients.gallery', ['patientId' => $this->patient->id])
        ->set('filterFrom', 'no-es-fecha')->assertSet('filterFrom', '')
        ->set('filterTo', '2026-02-30')->assertSet('filterTo', '')
        ->set('filterTo', '2026-02-28')->assertSet('filterTo', '2026-02-28');

    expect(fn () => Volt::test('patients.gallery', ['patientId' => $this->patient->id])->set('limit', 100000))
        ->toThrow(CannotUpdateLockedPropertyException::class);
});

test('no se empareja un PDF aunque esté marcado como foto', function () {
    $foto = mediaFile($this);
    $pdf = mediaFile($this, ['mime' => 'application/pdf']);

    expect(fn () => app(MediaService::class)->pair($foto, $pdf))->toThrow(ValidationException::class);
});

<?php

use App\Enums\PrescriptionStatus;
use App\Enums\UserRole;
use App\Events\PrescriptionCancelled;
use App\Events\PrescriptionIssued;
use App\Models\Clinic;
use App\Models\MedicalHistory;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\PrescriptionTemplate;
use App\Models\User;
use App\Services\MedicationCatalogService;
use App\Services\PrescriptionPdfService;
use App\Services\PrescriptionService;
use Database\Seeders\Permissions\PdfPermissionsSeeder;
use Database\Seeders\Permissions\PrescriptionsPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(PdfPermissionsSeeder::class);
    $this->seed(PrescriptionsPermissionsSeeder::class);

    $this->dentist = User::factory()->create(['name' => 'Ana Torres', 'title_prefix' => 'Dra.', 'cop_number' => '12345'])
        ->assignRole(UserRole::Dentist->value);
    $this->actingAs($this->dentist);
    $this->rx = app(PrescriptionService::class);
    $this->patient = Patient::factory()->create();
});

function rxLine(array $overrides = []): array
{
    return array_merge([
        'medication_name' => 'Amoxicilina 500 mg',
        'dosage' => '500',
        'unit' => 'mg',
        'route' => 'oral',
        'frequency' => 'cada 8 horas',
        'duration' => '7 días',
        'instructions' => 'Después de comer',
    ], $overrides);
}

test('crear un borrador guarda líneas en orden, quita las vacías y queda en la clínica', function () {
    $draft = $this->rx->createDraft($this->patient, $this->dentist, [
        rxLine(),
        rxLine(['medication_name' => '   ']),
        rxLine(['medication_name' => 'Ibuprofeno 400 mg', 'dosage' => '400', 'catalog_ref' => '7']),
    ], '  Control en una semana ');

    expect($draft->status)->toBe(PrescriptionStatus::Draft)
        ->and($draft->clinic_id)->toBe($this->dentist->clinic_id)
        ->and($draft->prescriber_id)->toBe($this->dentist->id)
        ->and($draft->issued_at)->toBeNull()
        ->and($draft->notes)->toBe('Control en una semana')
        ->and($draft->items)->toHaveCount(2)
        ->and($draft->items[0]->medication_name)->toBe('Amoxicilina 500 mg')
        ->and($draft->items[0]->sort_order)->toBe(0)
        ->and($draft->items[1]->catalog_ref)->toBe(7)
        ->and($draft->items[1]->clinic_id)->toBe($this->dentist->clinic_id);
});

test('datos raros del navegador no rompen el guardado: líneas que no son lista y catalog_ref inválido', function () {
    $draft = $this->rx->createDraft($this->patient, $this->dentist, [
        'texto suelto',
        rxLine(['catalog_ref' => '-3']),
        rxLine(['medication_name' => 'Paracetamol 500 mg', 'catalog_ref' => '1.5']),
    ]);

    expect($draft->items)->toHaveCount(2)
        ->and($draft->items->pluck('catalog_ref')->all())->toBe([null, null]);
});

test('un borrador sin medicamentos se rechaza y las longitudes se validan', function () {
    expect(fn () => $this->rx->createDraft($this->patient, $this->dentist, [rxLine(['medication_name' => ''])]))
        ->toThrow(ValidationException::class, 'Añade al menos un medicamento');

    expect(fn () => $this->rx->createDraft($this->patient, $this->dentist, [rxLine(['dosage' => str_repeat('9', 51)])]))
        ->toThrow(ValidationException::class, 'Línea 1: la dosis admite hasta 50 caracteres.');

    expect(Prescription::query()->count())->toBe(0);
});

test('editar un borrador reemplaza todas sus líneas', function () {
    $draft = $this->rx->createDraft($this->patient, $this->dentist, [rxLine(), rxLine(['medication_name' => 'Paracetamol 500 mg'])]);

    $this->rx->updateDraft($draft, [rxLine(['medication_name' => 'Clindamicina 300 mg'])], null);

    expect($draft->fresh()->items->pluck('medication_name')->all())->toBe(['Clindamicina 300 mg'])
        ->and(PrescriptionItem::query()->count())->toBe(1)
        ->and($draft->fresh()->notes)->toBeNull();
});

test('emitir congela prescriptor, COP y fecha; la emitida ya no se edita ni se vuelve a emitir', function () {
    Event::fake([PrescriptionIssued::class]);
    $draft = $this->rx->createDraft($this->patient, $this->dentist, [rxLine()]);

    $issued = $this->rx->issue($draft, $this->dentist);

    expect($issued->status)->toBe(PrescriptionStatus::Issued)
        ->and($issued->issued_at)->not->toBeNull()
        ->and($issued->prescriber_name)->toBe('Dra. Ana Torres')
        ->and($issued->license_number)->toBe('12345');
    Event::assertDispatched(PrescriptionIssued::class, fn ($e) => $e->prescriptionId === $issued->id && $e->patientId === $this->patient->id);

    // Cambiar el perfil después no reescribe la receta emitida.
    $this->dentist->update(['cop_number' => '99999', 'name' => 'Otro Nombre']);
    expect($issued->fresh()->license_number)->toBe('12345')
        ->and($issued->fresh()->prescriber_name)->toBe('Dra. Ana Torres');

    expect(fn () => $this->rx->updateDraft($issued, [rxLine()]))->toThrow(ValidationException::class, 'Solo se puede modificar una receta en borrador');
    expect(fn () => $this->rx->issue($issued, $this->dentist))->toThrow(ValidationException::class);
});

test('no se emite una receta sin líneas', function () {
    $draft = $this->rx->createDraft($this->patient, $this->dentist, [rxLine()]);
    $draft->items()->delete();

    expect(fn () => $this->rx->issue($draft, $this->dentist))->toThrow(ValidationException::class, 'sin medicamentos');
});

test('anular funciona desde borrador o emitida y falla si ya está anulada', function () {
    Event::fake([PrescriptionCancelled::class]);
    $issued = $this->rx->issue($this->rx->createDraft($this->patient, $this->dentist, [rxLine()]), $this->dentist);
    $draft = $this->rx->createDraft($this->patient, $this->dentist, [rxLine()]);

    expect($this->rx->cancel($issued)->status)->toBe(PrescriptionStatus::Cancelled)
        ->and($this->rx->cancel($draft)->status)->toBe(PrescriptionStatus::Cancelled)
        ->and($issued->fresh()->issued_at)->not->toBeNull();
    Event::assertDispatchedTimes(PrescriptionCancelled::class, 2);

    expect(fn () => $this->rx->cancel($issued))->toThrow(ValidationException::class, 'La receta ya está anulada.');
    expect(fn () => $this->rx->updateDraft($draft->fresh(), [rxLine()]))->toThrow(ValidationException::class);
});

test('plantillas: nombre único por clínica sin distinguir mayúsculas, renombrar y borrar', function () {
    $template = $this->rx->createTemplate('Post exodoncia', [rxLine(), rxLine(['medication_name' => ''])]);

    expect($template->items)->toHaveCount(1)
        ->and($template->items[0]['medication_name'])->toBe('Amoxicilina 500 mg');

    expect(fn () => $this->rx->createTemplate('post EXODONCIA', [rxLine()]))
        ->toThrow(ValidationException::class, 'Ya existe una plantilla con este nombre.');
    expect(fn () => $this->rx->createTemplate('  ', [rxLine()]))->toThrow(ValidationException::class);

    $this->rx->renameTemplate($template, 'Dolor post exodoncia');
    expect($template->fresh()->name)->toBe('Dolor post exodoncia');

    $this->rx->deleteTemplate($template);
    expect(PrescriptionTemplate::query()->count())->toBe(0);
});

test('avisos de seguridad muestran las alergias de la anamnesis sin bloquear la emisión', function () {
    expect($this->rx->warnings($this->patient)['allergies'])->toBe([]);

    MedicalHistory::query()->create([
        'clinic_id' => $this->patient->clinic_id,
        'patient_id' => $this->patient->id,
        'has_allergies' => true,
        'allergies' => 'Penicilina',
    ]);

    expect($this->rx->warnings($this->patient))->toBe(['allergies' => ['Alergias: Penicilina'], 'interaction_flags' => []]);

    $issued = $this->rx->issue($this->rx->createDraft($this->patient, $this->dentist, [rxLine()]), $this->dentist);
    expect($issued->status)->toBe(PrescriptionStatus::Issued);
});

test('una receta de otra clínica no es visible ni descargable', function () {
    $draft = $this->rx->createDraft($this->patient, $this->dentist, [rxLine()]);
    $other = Clinic::query()->create(['trade_name' => 'Otra clínica']);
    $foreign = User::factory()->create(['clinic_id' => $other->id])->assignRole(UserRole::Admin->value);

    $this->actingAs($foreign);

    expect(Prescription::query()->find($draft->id))->toBeNull();
    $this->get(route('prescriptions.pdf', $draft->id))->assertNotFound();
    $this->get(route('patients.prescriptions', $this->patient->id))->assertNotFound();
});

test('permisos por rol como DentalPin', function () {
    $roles = [
        UserRole::Admin->value => [true, true, true, true, true],
        UserRole::Dentist->value => [true, true, true, true, false],
        UserRole::Receptionist->value => [true, false, false, false, false],
        UserRole::Assistant->value => [true, false, false, false, false],
    ];

    foreach ($roles as $role => $expected) {
        $user = User::factory()->create()->assignRole($role);
        $perms = ['prescriptions.view', 'prescriptions.write', 'prescriptions.issue', 'medication_catalog.view', 'medication_catalog.manage'];
        expect(array_map(fn ($p) => $user->can($p), $perms))->toBe($expected, "rol $role");
    }
});

test('el PDF sale del snapshot, escapa el texto y marca borrador o anulada', function () {
    $draft = $this->rx->createDraft($this->patient, $this->dentist, [rxLine(['instructions' => '<b>tomar</b> con agua'])], 'Volver si hay fiebre');
    $pdf = app(PrescriptionPdfService::class);

    $draftHtml = $pdf->html($draft);
    expect($draftHtml)->toContain('BORRADOR — SIN VALIDEZ')
        ->toContain('&lt;b&gt;tomar&lt;/b&gt; con agua')
        ->not->toContain('<b>tomar</b>');

    $issued = $this->rx->issue($draft, $this->dentist);
    $this->dentist->update(['cop_number' => '99999']);
    $html = $pdf->html($issued->fresh());

    expect($html)->toContain('Receta médica')
        ->toContain('Rp.')
        ->toContain('Amoxicilina 500 mg')
        ->toContain('cada 8 horas')
        ->toContain('Dra. Ana Torres · COP 12345')
        ->toContain('Volver si hay fiebre')
        ->toContain(e($this->patient->full_name))
        ->not->toContain('99999')
        ->not->toContain('BORRADOR');

    $this->get(route('prescriptions.pdf', $issued))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    $this->rx->cancel($issued->fresh());
    expect($pdf->html($issued->fresh()))->toContain('RECETA ANULADA');
});

test('la receta antigua por plantilla sigue igual (asistente sin acceso) y la nueva lista sí la ve', function () {
    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);
    $issued = $this->rx->issue($this->rx->createDraft($this->patient, $this->dentist, [rxLine()]), $this->dentist);
    $this->actingAs($assistant);

    $this->get(route('patients.prescription.pdf', $this->patient))->assertForbidden();
    $this->get(route('patients.prescriptions', $this->patient))->assertOk()->assertSee('Amoxicilina 500 mg')->assertDontSee('data-testid="nueva-receta"', false);
    $this->get(route('prescriptions.pdf', $issued))->assertOk();
});

test('sin permiso no entra a las pantallas', function () {
    $nobody = User::factory()->create();
    $this->actingAs($nobody);

    $this->get(route('patients.prescriptions', $this->patient))->assertForbidden();
    $this->get(route('settings.medications.index'))->assertForbidden();
    $this->get(route('settings.prescription-templates.index'))->assertForbidden();
});

test('la ficha del paciente enlaza a sus recetas', function () {
    $this->get(route('patients.show', $this->patient))
        ->assertOk()
        ->assertSee('href="'.route('patients.prescriptions', $this->patient).'"', false);
});

test('pantalla: crear borrador desde el catálogo y una plantilla, emitir y anular con confirmación', function () {
    $admin = User::factory()->create(['cop_number' => null])->assignRole(UserRole::Admin->value);
    $this->actingAs($admin);
    app(MedicationCatalogService::class)->seedStarterSet();
    $template = $this->rx->createTemplate('Analgesia', [rxLine(['medication_name' => 'Paracetamol 500 mg'])]);

    $component = Volt::test('pages.prescriptions.index', ['patient' => $this->patient])
        ->call('startNew')
        ->set('catalogSearch', 'Clindam')
        ->assertViewHas('catalogResults', fn ($r) => $r->count() === 1 && $r->first()->name === 'Clindamicina 300 mg');

    $clindamycin = $component->viewData('catalogResults')->first();
    $component->call('addFromCatalog', $clindamycin->id)
        ->assertSet('lines.0.medication_name', 'Clindamicina 300 mg')
        ->assertSet('lines.0.catalog_ref', $clindamycin->id)
        ->set('lines.0.frequency', 'cada 6 horas')
        ->call('save')
        ->assertHasNoErrors();

    $draft = Prescription::query()->sole();
    expect($draft->items->sole()->catalog_ref)->toBe($clindamycin->id);

    $component->call('editDraft', $draft->id)
        ->call('applyTemplate', $template->id)
        ->assertSet('lines.0.medication_name', 'Paracetamol 500 mg')
        ->call('save')
        ->assertHasNoErrors();
    expect($draft->fresh()->items->pluck('medication_name')->all())->toBe(['Paracetamol 500 mg']);

    $component->call('askConfirm', 'issue', $draft->id)
        ->assertSee('Tu usuario no tiene número COP')
        ->call('confirm');
    expect($draft->fresh()->status)->toBe(PrescriptionStatus::Issued);

    $component->call('askConfirm', 'cancel', $draft->id)->call('confirm');
    expect($draft->fresh()->status)->toBe(PrescriptionStatus::Cancelled);
});

test('pantalla: guardar vacío muestra el error y guardar como plantilla funciona', function () {
    Volt::test('pages.prescriptions.index', ['patient' => $this->patient])
        ->call('startNew')
        ->call('save')
        ->assertHasErrors(['items'])
        ->set('lines.0.medication_name', 'Ibuprofeno 400 mg')
        ->set('templateName', 'Dolor leve')
        ->call('saveAsTemplate')
        ->assertHasNoErrors();

    expect(PrescriptionTemplate::query()->sole()->name)->toBe('Dolor leve')
        ->and(Prescription::query()->count())->toBe(0);
});

test('pantalla: recepción no puede crear, emitir ni anular', function () {
    $receptionist = User::factory()->create()->assignRole(UserRole::Receptionist->value);
    $draft = $this->rx->createDraft($this->patient, $this->dentist, [rxLine()]);
    $this->actingAs($receptionist);

    $component = Volt::test('pages.prescriptions.index', ['patient' => $this->patient])
        ->assertViewHas('canWrite', false)
        ->assertViewHas('canIssue', false);
    $component->call('startNew')->assertForbidden();

    Volt::test('pages.prescriptions.index', ['patient' => $this->patient])
        ->call('askConfirm', 'issue', $draft->id)
        ->assertForbidden();

    expect($draft->fresh()->status)->toBe(PrescriptionStatus::Draft);
});

test('pantalla de plantillas: renombrar con nombre repetido avisa y eliminar borra', function () {
    $a = $this->rx->createTemplate('Analgesia', [rxLine()]);
    $this->rx->createTemplate('Antibiótico', [rxLine()]);

    Volt::test('pages.settings.prescription-templates.index')
        ->assertSee('Analgesia')
        ->call('startRename', $a->id)
        ->set('newName', 'antibiótico')
        ->call('rename')
        ->assertHasErrors(['newName'])
        ->set('newName', 'Analgesia simple')
        ->call('rename')
        ->assertHasNoErrors()
        ->call('delete', $a->id);

    expect(PrescriptionTemplate::query()->pluck('name')->all())->toBe(['Antibiótico']);
});

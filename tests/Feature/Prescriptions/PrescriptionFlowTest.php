<?php

use App\Enums\PrescriptionStatus;
use App\Enums\UserRole;
use App\Models\MedicationCatalog;
use App\Models\Patient;
use App\Models\User;
use App\Services\PrescriptionService;
use Database\Seeders\MedicationCatalogSeeder;
use Database\Seeders\Permissions\PdfPermissionsSeeder;
use Database\Seeders\Permissions\PrescriptionsPermissionsSeeder;
use Database\Seeders\PrescriptionTemplateSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Volt\Volt;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(PdfPermissionsSeeder::class);
    $this->seed(PrescriptionsPermissionsSeeder::class);
    $this->seed(MedicationCatalogSeeder::class);
    $this->seed(PrescriptionTemplateSeeder::class);
});

test('el catálogo tiene 56 medicamentos para la clínica 1', function () {
    expect(MedicationCatalog::query()->withoutGlobalScope('clinic')->where('clinic_id', 1)->count())->toBe(56);
});

test('recepción no emite recetas pero asistente puede ver', function () {
    $patient = Patient::factory()->create();
    $reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);
    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);

    $this->actingAs($reception)
        ->get(route('patients.show', ['patient' => $patient, 'tab' => 'recetas']))
        ->assertOk();

    $this->actingAs($assistant)
        ->get(route('patients.show', ['patient' => $patient, 'tab' => 'recetas']))
        ->assertOk();

    $service = app(PrescriptionService::class);
    $dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);

    $this->actingAs($reception);
    expect(fn () => $service->createDraft($patient, $reception))->toThrow(HttpException::class);

    $this->actingAs($dentist);
    $rx = $service->createDraft($patient, $dentist);
    expect($rx->status)->toBe(PrescriptionStatus::Draft);
});

test('flujo emitir receta y descargar pdf con alergia en pdf', function () {
    $dentist = User::factory()->create([
        'cop_number' => '445566',
        'rne_number' => '1122',
    ])->assignRole(UserRole::Dentist->value);

    $patient = Patient::factory()->create();
    $patient->medicalHistory()->create([
        'has_allergies' => true,
        'allergies' => 'Penicilina',
    ]);

    $catalog = MedicationCatalog::query()->firstOrFail();

    $this->actingAs($dentist);

    $service = app(PrescriptionService::class);
    $rx = $service->createDraft($patient, $dentist);
    $service->syncDraftItems($rx, [[
        'medication_catalog_id' => $catalog->id,
        'drug_name' => $catalog->generic_name,
        'presentation' => $catalog->form,
        'dose' => $catalog->suggested_dose ?? '1 tableta',
        'frequency' => $catalog->suggested_frequency ?? 'cada 8 horas',
        'duration' => $catalog->suggested_duration ?? '3 días',
    ]]);
    $issued = $service->issue($rx->fresh(['items']), $dentist);

    expect($issued->status)->toBe(PrescriptionStatus::Issued)
        ->and($issued->prescriber_snapshot['cop'])->toBe('445566');

    $response = $this->get(route('prescriptions.pdf', $issued));
    $response->assertOk();
    $response->assertHeader('content-type', 'application/pdf');
});

test('anular receta emitida deja estado voided', function () {
    $dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $patient = Patient::factory()->create();
    $this->actingAs($dentist);

    $service = app(PrescriptionService::class);
    $rx = $service->createDraft($patient, $dentist);
    $service->syncDraftItems($rx, [[
        'drug_name' => 'Paracetamol',
        'dose' => '1 tableta',
        'frequency' => 'cada 8 horas',
    ]]);
    $issued = $service->issue($rx->fresh(['items']), $dentist);
    $voided = $service->void($issued, $dentist, 'Error de indicación');

    expect($voided->status)->toBe(PrescriptionStatus::Voided)
        ->and($voided->void_reason)->toBe('Error de indicación');
});

test('pestaña recetas lista borradores en livewire', function () {
    $dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $patient = Patient::factory()->create();
    $this->actingAs($dentist);

    app(PrescriptionService::class)->createDraft($patient, $dentist);

    Volt::test('patients.prescriptions-panel', ['patientId' => $patient->id])
        ->assertSee('Nueva receta')
        ->assertSee('Borrador');
});

<?php

use App\Enums\ClinicalNoteKind;
use App\Enums\DiagnosisType;
use App\Enums\DocumentKind;
use App\Enums\UserRole;
use App\Models\Clinic;
use App\Models\ClinicalNote;
use App\Models\ClinicalNoteDiagnosis;
use App\Models\DocumentTemplate;
use App\Models\Patient;
use App\Models\User;
use App\Policies\DocumentTemplatePolicy;
use App\Services\ClinicalPdfService;
use App\Support\ClinicClock;
use Database\Seeders\Cie10Seeder;
use Database\Seeders\Permissions\PdfPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(PdfPermissionsSeeder::class);
    $this->seed(Cie10Seeder::class);
});

test('el seeder da receta y consentimiento a admin y odontólogo', function () {
    expect(Role::findByName(UserRole::Admin->value)->hasPermissionTo('prescriptions.issue'))->toBeTrue()
        ->and(Role::findByName(UserRole::Admin->value)->hasPermissionTo('documents.issue'))->toBeTrue()
        ->and(Role::findByName(UserRole::Dentist->value)->hasPermissionTo('prescriptions.issue'))->toBeTrue()
        ->and(Role::findByName(UserRole::Dentist->value)->hasPermissionTo('documents.issue'))->toBeTrue()
        ->and(Role::findByName(UserRole::Receptionist->value)->hasPermissionTo('prescriptions.issue'))->toBeFalse()
        ->and(Role::findByName(UserRole::Receptionist->value)->hasPermissionTo('documents.issue'))->toBeFalse()
        ->and(Role::findByName(UserRole::Assistant->value)->hasPermissionTo('prescriptions.issue'))->toBeFalse()
        ->and(Role::findByName(UserRole::Assistant->value)->hasPermissionTo('documents.issue'))->toBeFalse();
});

test('recepción y asistente no descargan pdf clínico', function () {
    $patient = Patient::factory()->create();
    $policy = new DocumentTemplatePolicy;

    foreach ([UserRole::Receptionist, UserRole::Assistant] as $role) {
        $user = User::factory()->create()->assignRole($role->value);

        expect($policy->issuePrescription($user, $patient))->toBeFalse()
            ->and($policy->issueConsent($user, $patient))->toBeFalse();

        $this->actingAs($user)
            ->get(route('patients.prescription.pdf', $patient))
            ->assertForbidden();
        $this->actingAs($user)
            ->get(route('patients.consent.pdf', $patient))
            ->assertForbidden();
    }
});

test('la policy niega un paciente de otra clínica', function () {
    $dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $other = Clinic::query()->create([
        'trade_name' => 'Otra clínica',
        'portal_channels' => ['email'],
    ]);
    $patient = Patient::factory()->make(['clinic_id' => $other->id]);

    expect((new DocumentTemplatePolicy)->issuePrescription($dentist, $patient))->toBeFalse();
});

test('el odontólogo descarga receta y consentimiento con datos de lima', function () {
    Carbon::setTestNow(Carbon::parse('2026-10-10 03:00:00', 'UTC'));

    $dentist = User::factory()->create([
        'name' => 'Ana Pérez',
        'title_prefix' => 'Dra.',
        'cop_number' => '12345',
        'rne_number' => '9988',
    ])->assignRole(UserRole::Dentist->value);

    Clinic::query()->whereKey(1)->update([
        'trade_name' => 'Consultorio Lima',
        'ruc' => '20123456789',
    ]);

    $patient = Patient::factory()->create([
        'first_names' => 'Lucía',
        'paternal_surname' => 'Quispe',
        'maternal_surname' => 'Rojas',
        'document_number' => '44556677',
        'clinical_record_number' => 'HC-000042',
    ]);

    $this->actingAs($dentist);

    ClinicalNoteDiagnosis::query()->create([
        'clinical_note_id' => ClinicalNote::query()->create([
            'patient_id' => $patient->id,
            'author_id' => $dentist->id,
            'kind' => ClinicalNoteKind::Evolution,
            'body' => 'Control',
        ])->id,
        'patient_id' => $patient->id,
        'icd10_code' => 'K02.1',
        'type' => DiagnosisType::Definitive,
        'created_by' => $dentist->id,
    ]);

    $html = app(ClinicalPdfService::class)->html($patient, $dentist, DocumentKind::Prescription);

    expect($html)->toContain('Consultorio Lima')
        ->and($html)->toContain('RUC 20123456789')
        ->and($html)->toContain('Quispe Rojas, Lucía')
        ->and($html)->toContain('DNI 44556677')
        ->and($html)->toContain('Dra. Ana Pérez')
        ->and($html)->toContain('COP 12345')
        ->and($html)->toContain('RNE 9988')
        ->and($html)->toContain('K02.1')
        ->and($html)->toContain('Caries de la dentina')
        ->and($html)->toContain('09/10/2026')
        ->and($html)->toContain(ClinicalPdfService::LEGEND)
        ->and($html)->not->toContain('SUNAT')
        ->and(ClinicClock::today()->format('d/m/Y'))->toBe('09/10/2026');

    $this->get(route('patients.prescription.pdf', $patient))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    $consent = $this->get(route('patients.consent.pdf', $patient));
    $consent->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($consent->headers->get('content-disposition'))->toContain('consentimiento-HC-000042.pdf')
        ->and($consent->getContent())->toStartWith('%PDF');

    Carbon::setTestNow();
});

test('editar la plantilla crea otra versión y el pdf usa la activa', function () {
    $dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $patient = Patient::factory()->create(['first_names' => 'Mario', 'paternal_surname' => 'Díaz']);
    $this->actingAs($dentist);

    $pdf = app(ClinicalPdfService::class);
    $pdf->html($patient, $dentist, DocumentKind::Consent);

    $current = DocumentTemplate::query()
        ->where('kind', DocumentKind::Consent)
        ->where('is_active', true)
        ->first();

    expect($current)->not->toBeNull()->and($current->version)->toBe(1);

    $pdf->revise($current, 'Consentimiento de la clínica', 'Texto propio de {{paciente}} el {{fecha}}.');

    $previous = DocumentTemplate::query()->where('kind', DocumentKind::Consent)->where('version', 1)->first();

    expect(DocumentTemplate::query()->where('kind', DocumentKind::Consent)->count())->toBe(2)
        ->and($previous?->is_active)->toBeFalse();

    $html = $pdf->html($patient, $dentist, DocumentKind::Consent);

    expect($html)->toContain('Texto propio de')
        ->and($html)->toContain('Díaz')
        ->and($html)->toContain(ClinicalPdfService::LEGEND);
});

test('la ficha y la historia muestran la descarga solo a quien puede emitir', function () {
    $patient = Patient::factory()->create();
    $dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);

    $this->actingAs($dentist);
    $this->get(route('patients.show', $patient))
        ->assertOk()
        ->assertSee(route('patients.prescription.pdf', $patient), false)
        ->assertSee(route('patients.consent.pdf', $patient), false);
    $this->get(route('patients.clinical', $patient))
        ->assertOk()
        ->assertSee('Descargar receta')
        ->assertSee('Descargar consentimiento');

    $this->actingAs($assistant);
    $this->get(route('patients.show', $patient))
        ->assertOk()
        ->assertDontSee('Descargar receta')
        ->assertDontSee('Descargar consentimiento');

    // Asistente sin clinical.view (decisión PASO A, 2026-10-10): la historia clínica responde 403.
    $this->get(route('patients.clinical', $patient))->assertForbidden();
});

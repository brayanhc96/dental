<?php

use App\Enums\ClinicalNoteKind;
use App\Enums\DiagnosisType;
use App\Enums\UserRole;
use App\Exceptions\DomainRuleException;
use App\Models\ClinicalNote;
use App\Models\Patient;
use App\Models\User;
use App\Services\ClinicalNoteService;
use App\Support\Cie10Catalog;
use Database\Seeders\Cie10Seeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('el catálogo CIE-10 se importa desde JSON', function () {
    $count = Cie10Catalog::import(database_path('data/cie10.json'));

    expect($count)->toBe(8)
        ->and(DB::table('icd10_codes')->where('code', 'K02.1')->value('description'))->toBe('Caries de la dentina');
});

test('la evolución se cifra, se audita la apertura y la nota firmada no se borra', function () {
    $this->actingAs(recordDentist());
    $patient = Patient::factory()->create();
    $notes = app(ClinicalNoteService::class);

    $notes->view($patient);
    $note = $notes->write($patient, ClinicalNoteKind::Evolution, 'Dolor en la pieza 16');

    expect($note->body)->toBe('Dolor en la pieza 16')
        ->and(DB::table('clinical_notes')->where('id', $note->id)->value('body'))->not->toContain('Dolor')
        ->and(DB::table('audit_logs')->where('action', 'clinical_record.viewed')->where('auditable_id', $patient->id)->exists())->toBeTrue();

    $notes->discard($note);
    expect(ClinicalNote::query()->find($note->id))->toBeNull()
        ->and(ClinicalNote::withTrashed()->find($note->id))->not->toBeNull();

    $signed = $notes->write($patient, ClinicalNoteKind::Evolution, 'Control sin dolor');
    $notes->sign($signed);

    expect(fn () => $notes->discard($signed->fresh()))->toThrow(DomainRuleException::class);
});

test('recepción no abre la historia y un CIE-10 ajeno al catálogo se rechaza', function () {
    $this->seed(Cie10Seeder::class);
    $patient = Patient::factory()->create();
    $notes = app(ClinicalNoteService::class);

    $this->actingAs(User::factory()->create()->assignRole(UserRole::Receptionist->value));
    expect(fn () => $notes->view($patient))->toThrow(AuthorizationException::class);

    $this->actingAs(recordDentist());
    $note = $notes->write($patient, ClinicalNoteKind::Diagnosis, 'Caries de dentina');

    expect(fn () => $notes->diagnose($note, 'Z99.9', DiagnosisType::Definitive))
        ->toThrow(ValidationException::class);

    $diagnosis = $notes->diagnose($note, 'k02.1', DiagnosisType::Definitive, [16]);

    expect($diagnosis->icd10_code)->toBe('K02.1')
        ->and($diagnosis->teeth)->toBe([16]);
});

function recordDentist(): User
{
    return User::factory()->create()->assignRole(UserRole::Dentist->value);
}

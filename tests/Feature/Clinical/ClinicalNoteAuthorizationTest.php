<?php

use App\Enums\ClinicalNoteKind;
use App\Enums\UserRole;
use App\Models\Patient;
use App\Models\User;
use App\Services\ClinicalNoteService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('el asistente crea notas pero no firma ni descarta', function () {
    $patient = Patient::factory()->create();
    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);
    $this->actingAs($assistant);

    $notes = app(ClinicalNoteService::class);
    $note = $notes->write($patient, ClinicalNoteKind::Evolution, 'Apoyo en sillón');

    expect(fn () => $notes->sign($note))->toThrow(AuthorizationException::class)
        ->and(fn () => $notes->discard($note))->toThrow(AuthorizationException::class);
});

test('el odontólogo firma y guarda signed_by', function () {
    $patient = Patient::factory()->create();
    $dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->actingAs($dentist);

    $notes = app(ClinicalNoteService::class);
    $note = $notes->write($patient, ClinicalNoteKind::Evolution, 'Control');
    $signed = $notes->sign($note);

    expect($signed->signed_by)->toBe($dentist->id)
        ->and($signed->signed_at)->not->toBeNull();
});

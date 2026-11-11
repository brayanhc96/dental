<?php

use App\Enums\PeriodontogramStatus;
use App\Enums\UserRole;
use App\Models\Clinic;
use App\Models\Patient;
use App\Models\PeriodontogramSnapshot;
use App\Models\User;
use App\Services\PeriodontogramPdfService;
use App\Services\PeriodontogramService;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->dentist = User::factory()->create(['cop_number' => '54321'])->assignRole(UserRole::Dentist->value);
    $this->actingAs($this->dentist);

    $this->patient = Patient::factory()->create(['birth_date' => '1990-01-01']);
    $service = app(PeriodontogramService::class);
    $this->snapshot = $service->openDraft($this->patient);
    $service->updateSite($this->snapshot, 16, 'MV', ['probing_depth_mm' => 6, 'gingival_margin_mm' => 1, 'bleeding' => true]);
    $service->updateTooth($this->snapshot, 18, ['is_present' => false]);
    $this->snapshot = $service->close($this->snapshot, 'Control en 3 meses.');
});

test('descarga el PDF del periodontograma y lo audita', function () {
    $response = $this->get(route('patients.periodontogram.pdf', [$this->patient, $this->snapshot]));

    $response->assertOk();
    $response->assertHeader('content-type', 'application/pdf');
    expect(strlen((string) $response->getContent()))->toBeGreaterThan(500);

    $this->assertDatabaseHas('audit_logs', [
        'action' => 'clinical_record.viewed',
        'auditable_type' => $this->snapshot->getMorphClass(),
        'auditable_id' => $this->snapshot->id,
    ]);
});

test('la vista del PDF incluye índices, grilla y notas', function () {
    $html = view('pdf.periodontogram', app(PeriodontogramPdfService::class)->viewData($this->snapshot))->render();

    expect($html)->toContain('Periodontograma')
        ->toContain('Arcada superior')
        ->toContain('Arcada inferior')
        ->toContain('Control en 3 meses.')
        ->toContain('COP 54321')
        ->toContain('very-deep')
        ->toContain('18 (aus.)');
});

test('el asistente no descarga el PDF (requiere historia clínica)', function () {
    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);

    $this->actingAs($assistant)
        ->get(route('patients.periodontogram.pdf', [$this->patient, $this->snapshot]))
        ->assertForbidden();
});

test('recepción no descarga el PDF', function () {
    $reception = User::factory()->create()->assignRole(UserRole::Receptionist->value);

    $this->actingAs($reception)
        ->get(route('patients.periodontogram.pdf', [$this->patient, $this->snapshot]))
        ->assertForbidden();
});

test('no descarga un examen con otro paciente en la URL', function () {
    $otherPatient = Patient::factory()->create(['birth_date' => '1985-05-05']);

    $this->get(route('patients.periodontogram.pdf', [$otherPatient, $this->snapshot]))
        ->assertNotFound();
});

test('no descarga exámenes de otra clínica', function () {
    $other = Clinic::query()->create(['trade_name' => 'Remota']);
    $foreignPatient = Patient::factory()->create(['clinic_id' => $other->id]);
    $foreign = (new PeriodontogramSnapshot)->forceFill([
        'clinic_id' => $other->id,
        'patient_id' => $foreignPatient->id,
        'status' => PeriodontogramStatus::Closed,
        'recorded_on' => '2026-11-01',
    ]);
    $foreign->save();

    $this->get(route('patients.periodontogram.pdf', [$foreignPatient, $foreign]))
        ->assertNotFound();

    $this->get(route('patients.periodontogram.pdf', [$this->patient, $foreign]))
        ->assertNotFound();
});

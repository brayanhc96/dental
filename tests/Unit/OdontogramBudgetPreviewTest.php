<?php

use App\Enums\FindingCondition;
use App\Enums\UserRole;
use App\Models\Patient;
use App\Models\User;
use App\Services\OdontogramService;
use App\Services\PriceResolver;
use App\Support\Fdi;
use App\Support\OdontogramBudgetPreview;
use Database\Seeders\CatalogoMinsaSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\ServiceCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CatalogoMinsaSeeder::class);
    $this->seed(ServiceCatalogSeeder::class);

    $this->actingAs(User::factory()->create()->assignRole(UserRole::Dentist->value));
});

test('solo los hallazgos en rojo entran al borrador de presupuesto', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);
    $charts = app(OdontogramService::class);
    $chart = $charts->openInitial($patient, Fdi::defaultForAge($patient->age));

    $charts->recordFinding($chart, [
        'finding_code' => 'fractura',
        'tooth' => 16,
    ]);

    $charts->recordFinding($chart, [
        'finding_code' => 'restauracion_definitiva',
        'tooth' => 11,
        'surfaces' => ['O'],
        'condition' => FindingCondition::Good,
        'abbreviation' => 'AM',
    ]);

    $findings = $chart->findings()->whereNull('voided_at')->with('catalog')->get();
    $lines = OdontogramBudgetPreview::lines($findings, $patient->clinic_id, app(PriceResolver::class));

    expect($lines)->toHaveCount(1)
        ->and($lines[0]['amount'])->toBe('S/ 160.00');
});

test('un hallazgo rojo ya resuelto por tratamiento no vuelve al borrador', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);
    $charts = app(OdontogramService::class);
    $chart = $charts->openInitial($patient, Fdi::defaultForAge($patient->age));

    $fracture = $charts->recordFinding($chart, ['finding_code' => 'fractura', 'tooth' => 16]);
    $fracture->forceFill(['resolved_at' => now()])->save();

    $findings = $chart->findings()->whereNull('voided_at')->with('catalog')->get();

    expect(OdontogramBudgetPreview::lines($findings, $patient->clinic_id, app(PriceResolver::class)))->toBe([]);
});

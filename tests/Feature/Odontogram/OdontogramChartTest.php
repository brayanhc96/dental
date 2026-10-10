<?php

use App\Enums\Dentition;
use App\Enums\FindingCondition;
use App\Enums\OdontogramStatus;
use App\Enums\OdontogramType;
use App\Enums\UserRole;
use App\Exceptions\DomainRuleException;
use App\Models\Patient;
use App\Models\User;
use App\Services\OdontogramService;
use Database\Seeders\CatalogoMinsaSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CatalogoMinsaSeeder::class);
});

test('el inicial es único, la caries queda en rojo y la evolución cierra el anterior', function () {
    $this->actingAs(chartDentist());
    $patient = Patient::factory()->create();
    $charts = app(OdontogramService::class);

    $initial = $charts->openInitial($patient, Dentition::Adult);

    expect($initial->type)->toBe(OdontogramType::Initial)
        ->and($initial->version)->toBe(1);

    expect(fn () => $charts->openInitial($patient, Dentition::Adult))->toThrow(DomainRuleException::class);

    expect(fn () => $charts->recordFinding($initial, [
        'finding_code' => 'lesion_caries',
        'tooth' => 16,
        'surfaces' => ['O'],
        'abbreviation' => 'CE',
        'condition' => FindingCondition::Good,
    ]))->toThrow(ValidationException::class);

    $caries = $charts->recordFinding($initial, [
        'finding_code' => 'lesion_caries',
        'tooth' => 16,
        'surfaces' => ['O'],
        'abbreviation' => 'CE',
    ]);

    expect($caries->condition)->toBe(FindingCondition::Bad)
        ->and($caries->surfaces)->toBe(['O']);

    $evolution = $charts->evolve($initial->fresh());

    expect($evolution->type)->toBe(OdontogramType::Evolution)
        ->and($evolution->version)->toBe(2)
        ->and($initial->fresh()->status)->toBe(OdontogramStatus::Closed);

    expect(fn () => $charts->recordFinding($initial->fresh(), [
        'finding_code' => 'lesion_caries',
        'tooth' => 26,
        'surfaces' => ['M'],
        'abbreviation' => 'CE',
    ]))->toThrow(DomainRuleException::class);
});

test('el asistente no anula un hallazgo y la arcada no pide pieza', function () {
    $dentist = chartDentist();
    $this->actingAs($dentist);
    $patient = Patient::factory()->create();
    $charts = app(OdontogramService::class);
    $chart = $charts->openInitial($patient, Dentition::Adult);

    expect(fn () => $charts->recordFinding($chart, [
        'finding_code' => 'diastema',
        'tooth' => 11,
    ]))->toThrow(ValidationException::class);

    $arch = $charts->recordFinding($chart, [
        'finding_code' => 'edentulo_total',
        'arch' => 'upper',
    ]);

    expect($arch->tooth)->toBeNull()
        ->and($arch->condition)->toBe(FindingCondition::Good);

    $this->actingAs(User::factory()->create()->assignRole(UserRole::Assistant->value));
    expect(fn () => $charts->voidFinding($arch, 'registro duplicado'))->toThrow(AuthorizationException::class);

    $this->actingAs(User::factory()->create()->assignRole(UserRole::Admin->value));
    $voided = $charts->voidFinding($arch->fresh(), 'registro duplicado');

    expect($voided->voided_at)->not->toBeNull()
        ->and($voided->void_reason)->toBe('registro duplicado');
});

function chartDentist(): User
{
    return User::factory()->create()->assignRole(UserRole::Dentist->value);
}

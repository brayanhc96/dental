<?php

use App\Enums\Dentition;
use App\Enums\UserRole;
use App\Models\Patient;
use App\Models\Service;
use App\Models\ServicePrice;
use App\Models\User;
use App\Services\OdontogramService;
use Database\Seeders\CatalogoMinsaSeeder;
use Database\Seeders\Permissions\BudgetPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\ServiceCatalogSeeder;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BudgetPermissionsSeeder::class);
    $this->seed(CatalogoMinsaSeeder::class);
    $this->seed(ServiceCatalogSeeder::class);
});

test('el odontograma enlaza el presupuesto y el descuento se ve antes de guardar', function () {
    $dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->actingAs($dentist);
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);

    Volt::test('pages.patients.odontogram', ['patient' => $patient])
        ->assertSee('Presupuesto');

    $chart = app(OdontogramService::class)->openInitial($patient, Dentition::Adult);
    app(OdontogramService::class)->recordFinding($chart, [
        'finding_code' => 'lesion_caries',
        'tooth' => 16,
        'surfaces' => ['O'],
        'abbreviation' => 'CE',
    ]);

    Volt::test('pages.patients.budget', ['patient' => $patient])
        ->call('generate')
        ->assertSee('Resina simple (caries de esmalte)')
        ->assertSee('S/ 120.00')
        ->set('discount', '10')
        ->assertSee('S/ 110.00')
        ->call('saveDiscount')
        ->assertHasNoErrors()
        ->call('acceptQuote')
        ->assertSee('Aprobado');
});

test('enviar, nueva versión y firma en consultorio desde la pantalla', function () {
    $dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->actingAs($dentist);
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);
    $chart = app(OdontogramService::class)->openInitial($patient, Dentition::Adult);
    app(OdontogramService::class)->recordFinding($chart, [
        'finding_code' => 'lesion_caries',
        'tooth' => 16,
        'surfaces' => ['O'],
        'abbreviation' => 'CE',
    ]);

    Volt::test('pages.patients.budget', ['patient' => $patient])
        ->call('generate')
        ->call('sendQuote')
        ->assertSee('Enviado')
        ->call('newVersion')
        ->assertSee('v2')
        ->assertSee('Borrador')
        ->set('signerName', 'Luis Gómez')
        ->call('acceptInClinic')
        ->assertSee('Aprobado')
        ->assertSee('Luis Gómez');
});

test('el asistente ve el presupuesto sin montos', function () {
    $dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->actingAs($dentist);
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);
    $chart = app(OdontogramService::class)->openInitial($patient, Dentition::Adult);
    app(OdontogramService::class)->recordFinding($chart, [
        'finding_code' => 'lesion_caries',
        'tooth' => 16,
        'surfaces' => ['O'],
        'abbreviation' => 'CE',
    ]);

    Volt::test('pages.patients.budget', ['patient' => $patient])->call('generate');

    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);
    $this->actingAs($assistant);

    Volt::test('pages.patients.budget', ['patient' => $patient])
        ->assertSee('Resina simple (caries de esmalte)')
        ->assertDontSee('S/')
        ->call('generate')
        ->assertForbidden();
});

test('hallazgo sin precio avisa y el manual entra con servicio del catálogo', function () {
    $dentist = User::factory()->create()->assignRole(UserRole::Dentist->value);
    $this->actingAs($dentist);
    ServicePrice::query()
        ->where('service_id', Service::query()->where('code', 'CIR-EXO')->value('id'))
        ->update(['price' => null]);
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);
    $chart = app(OdontogramService::class)->openInitial($patient, Dentition::Adult);
    app(OdontogramService::class)->recordFinding($chart, [
        'finding_code' => 'extraccion_indicada',
        'tooth' => 18,
        'abbreviation' => 'EX',
    ]);
    $macro = app(OdontogramService::class)->recordFinding($chart, [
        'finding_code' => 'macrodoncia',
        'tooth' => 11,
        'abbreviation' => 'MAC',
    ]);

    $rx = Service::query()->where('code', 'RX-PER')->firstOrFail();

    Volt::test('pages.patients.budget', ['patient' => $patient])
        ->call('generate')
        ->assertSee('Falta definir el precio de Exodoncia simple.')
        ->set('manualServiceId', $rx->id)
        ->call('addManual', $macro->id)
        ->assertSee('Radiografía periapical')
        ->assertSee('S/ 15.00');
});

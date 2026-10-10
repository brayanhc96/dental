<?php

use App\Enums\UserRole;
use App\Models\Patient;
use App\Models\User;
use Database\Seeders\ClinicScheduleSeeder;
use Database\Seeders\Permissions\CashPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CashPermissionsSeeder::class);
    $this->seed(ClinicScheduleSeeder::class);
});

test('el asistente no accede a cobro ni caja', function () {
    $patient = Patient::factory()->create();
    $assistant = User::factory()->create()->assignRole(UserRole::Assistant->value);

    $this->actingAs($assistant)
        ->get(route('patients.payment', $patient))
        ->assertForbidden();

    $this->actingAs($assistant)
        ->get(route('cash.session'))
        ->assertForbidden();
});

test('recepción abre caja y ve pantalla de cobro', function () {
    $patient = Patient::factory()->create();
    $user = User::factory()->create()->assignRole(UserRole::Receptionist->value);
    $this->actingAs($user);

    Volt::test('pages.cash.session')
        ->set('opening_amount', '50.00')
        ->call('openSession')
        ->assertHasNoErrors();

    $this->get(route('patients.payment', $patient))->assertOk();
});

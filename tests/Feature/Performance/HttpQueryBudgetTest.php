<?php

use App\Models\Patient;
use App\Models\User;
use Database\Seeders\CatalogoMinsaSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CatalogoMinsaSeeder::class);

    $this->admin = User::query()->where('email', 'admin@consultorio.test')->first();
    $this->actingAs($this->admin);
});

test('dashboard no excede presupuesto de consultas SQL', function () {
    Cache::flush();

    $queries = countDatabaseQueries(fn () => $this->get(route('dashboard'))->assertOk());

    expect($queries)->toBeLessThanOrEqual(35);
});

test('listado de pacientes no excede presupuesto de consultas SQL', function () {
    Patient::factory()->count(3)->create();
    Cache::flush();

    $queries = countDatabaseQueries(fn () => $this->get(route('patients.index'))->assertOk());

    expect($queries)->toBeLessThanOrEqual(40);
});

test('odontograma no excede presupuesto de consultas SQL', function () {
    $patient = Patient::factory()->create(['birth_date' => '1990-01-01']);
    Cache::flush();

    $queries = countDatabaseQueries(fn () => $this->get(route('patients.odontogram', $patient))->assertOk());

    expect($queries)->toBeLessThanOrEqual(55);
});

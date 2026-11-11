<?php

use App\Models\Appointment;
use App\Models\ClinicalNote;
use App\Models\Odontogram;
use App\Models\OdontogramFinding;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Quote;
use App\Models\Recall;
use App\Models\TreatmentPlan;
use Database\Seeders\DemoSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('demo seeder crea 14 pacientes ficticios con datos clínicos de demo', function () {
    $this->seed(DemoSeeder::class);

    expect(Patient::query()->where('document_number', 'like', '9999%')->count())->toBe(14)
        ->and(Odontogram::query()->count())->toBeGreaterThanOrEqual(14)
        ->and(OdontogramFinding::query()->count())->toBeGreaterThan(80)
        ->and(TreatmentPlan::query()->count())->toBeGreaterThanOrEqual(14)
        ->and(Quote::query()->count())->toBeGreaterThanOrEqual(10)
        ->and(Appointment::query()->count())->toBeGreaterThan(30)
        ->and(ClinicalNote::query()->count())->toBeGreaterThan(20)
        ->and(Recall::query()->count())->toBeGreaterThanOrEqual(14)
        ->and(Payment::query()->count())->toBeGreaterThanOrEqual(5);
});

test('demo seeder es idempotente por dni', function () {
    $this->seed(DemoSeeder::class);
    $first = Patient::query()->where('document_number', 'like', '9999%')->count();

    $this->seed(DemoSeeder::class);

    expect(Patient::query()->where('document_number', 'like', '9999%')->count())->toBe($first);
});

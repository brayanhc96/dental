<?php

use App\Exceptions\MissingClinicContextException;
use App\Jobs\CountClinicPatients;
use App\Models\Clinic;
use App\Models\Patient;
use App\Queue\Middleware\ApplyClinicContext;
use App\Support\ClinicContext;
use Tests\Support\Queue\ProbeMissingClinicJob;
use Tests\Support\Queue\ProbePatientCountJob;

beforeEach(function (): void {
    ClinicContext::clear();
});

test('sin contexto de clínica el scope tenant no devuelve filas', function () {
    $clinic = Clinic::query()->find(1) ?? Clinic::factory()->create();
    Patient::factory()->create(['clinic_id' => $clinic->id]);

    expect(Patient::query()->count())->toBe(0);
});

test('el middleware de cola con clinic_id solo cuenta pacientes de esa clínica', function () {
    $clinicA = Clinic::query()->find(1) ?? Clinic::factory()->create();
    $clinicB = Clinic::query()->create(['trade_name' => 'Clínica B']);

    Patient::factory()->count(2)->create(['clinic_id' => $clinicA->id]);
    Patient::factory()->create(['clinic_id' => $clinicB->id]);

    $job = new CountClinicPatients($clinicA->id);
    $middleware = new ApplyClinicContext();

    $count = $middleware->handle($job, fn (CountClinicPatients $queued) => $queued->handle());

    expect($count)->toBe(2);
});

test('un job con middleware y sin clinic_id falla al procesarse', function () {
    expect(fn () => dispatch_sync(new ProbeMissingClinicJob()))->toThrow(MissingClinicContextException::class);
});

test('un job en cola sin contexto de clínica no ve datos tenant', function () {
    $clinic = Clinic::query()->find(1) ?? Clinic::factory()->create();
    Patient::factory()->create(['clinic_id' => $clinic->id]);

    $job = new ProbePatientCountJob();
    $job->handle();

    expect($job->seen)->toBe(0);
});

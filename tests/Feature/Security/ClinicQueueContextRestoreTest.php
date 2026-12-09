<?php

use App\Exceptions\MissingClinicContextException;
use App\Jobs\CountClinicPatients;
use App\Models\Clinic;
use App\Support\ClinicContext;
use Tests\Support\Queue\ProbeMissingClinicJob;

// Con QUEUE_CONNECTION=sync el job corre dentro de la petición: al terminar, la clínica
// de la petición debe seguir activa (antes quedaba vacía y el scope tenant devolvía 0 filas).

test('tras un job en cola sync se restaura el contexto de clínica previo', function () {
    $other = Clinic::query()->create(['trade_name' => 'Clínica B']);
    ClinicContext::set(1);

    CountClinicPatients::dispatch((int) $other->id)->onConnection('sync');

    expect(ClinicContext::id())->toBe(1);
});

test('si el job sync falla también se restaura el contexto previo', function () {
    ClinicContext::set(1);

    expect(fn () => dispatch(new ProbeMissingClinicJob)->onConnection('sync'))
        ->toThrow(MissingClinicContextException::class);

    expect(ClinicContext::id())->toBe(1);
});

test('sin contexto previo el job sync deja el contexto vacío', function () {
    ClinicContext::clear();

    CountClinicPatients::dispatch(1)->onConnection('sync');

    expect(ClinicContext::id())->toBeNull();
});

<?php

use App\Models\Patient;
use App\Models\User;
use App\Support\TvDisplayName;

test('patient tv name uses initial and uppercased surnames', function () {
    $patient = new Patient([
        'first_names' => 'Diego',
        'paternal_surname' => 'Gonzales',
        'maternal_surname' => 'Villalobos',
    ]);

    expect(TvDisplayName::patient($patient))->toBe('D. GONZALES VILLALOBOS');
});

test('patient tv name handles accents', function () {
    $patient = new Patient([
        'first_names' => 'María',
        'paternal_surname' => 'Pérez',
        'maternal_surname' => null,
    ]);

    expect(TvDisplayName::patient($patient))->toBe('M. PÉREZ');
});

test('professional tv name uses title prefix and abbreviated name', function () {
    $user = new User([
        'name' => 'Juan Corado Portocarrero',
        'title_prefix' => 'Dr.',
    ]);

    expect(TvDisplayName::professional($user))->toBe('Dr. J CORADO PORTOCARRERO');
});

test('call announcement text is spanish and includes room', function () {
    $patient = new Patient([
        'first_names' => 'Diego',
        'paternal_surname' => 'Gonzales',
        'maternal_surname' => null,
    ]);

    expect(TvDisplayName::callAnnouncement($patient, 'C-1'))
        ->toContain('Paciente D. GONZALES')
        ->toContain('consultorio C 1');
});

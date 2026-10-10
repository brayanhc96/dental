<?php

use Livewire\Volt\Volt;

Volt::route('pacientes/{patient}/presupuesto', 'pages.patients.budget')
    ->middleware(['auth', 'can:clinical.view'])
    ->name('patients.budget');

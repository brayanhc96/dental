<?php

use Livewire\Volt\Volt;

Volt::route('pacientes/{patient}/presupuesto', 'pages.patients.budget')
    ->middleware(['auth']) // autorización en mount() con PatientPolicy::viewOdontogram
    ->name('patients.budget');

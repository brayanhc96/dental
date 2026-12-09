<?php

use Livewire\Volt\Volt;

// Ortodoncia (réplica DentalPin `orthodontics`, 2026-12-04): bandeja de casos de la clínica
// (?caso= abre la ficha) y pestaña por paciente. PatientPolicy::view se comprueba en mount().
Volt::route('ortodoncia', 'pages.orthodontics.index')
    ->middleware(['auth', 'can:orthodontics.cases.read'])
    ->name('orthodontics.index');

Volt::route('pacientes/{patient}/ortodoncia', 'pages.orthodontics.patient')
    ->middleware(['auth', 'can:orthodontics.cases.read'])
    ->name('patients.orthodontics');

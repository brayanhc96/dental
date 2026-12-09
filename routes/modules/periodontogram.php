<?php

use Livewire\Volt\Volt;

// Periodontograma SEPA (réplica DentalPin `periodontogram`): sesiones fechadas, sondaje por sitio, índices
// y comparación entre fechas. Módulo aparte del odontograma MINSA. PatientPolicy::view se comprueba en mount().
Volt::route('pacientes/{patient}/periodontograma', 'pages.periodontogram.index')
    ->middleware(['auth', 'can:periodontogram.read'])
    ->name('patients.periodontogram');

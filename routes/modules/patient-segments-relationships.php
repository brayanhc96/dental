<?php

use App\Services\PatientSegmentsService;
use Livewire\Volt\Volt;

// Grupos de pacientes (réplica DentalPin `patient_segments`).
Volt::route('pacientes/grupos', 'pages.patient-segments.index')
    ->middleware(['auth', 'can:'.PatientSegmentsService::READ])
    ->name('patient-segments.index');

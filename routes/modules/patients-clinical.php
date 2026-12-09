<?php

use Livewire\Volt\Volt;

// Anamnesis normalizada (réplica DentalPin `patients_clinical`): alergias, medicación, enfermedades,
// cirugías, contexto médico y contacto de emergencia. Se abre desde la ficha del paciente.
// El acceso fino (medical.* / emergency.*) y PatientPolicy::view se comprueban en el componente.
Volt::route('pacientes/{patient}/antecedentes', 'pages.patients-clinical.index')
    ->middleware(['auth'])
    ->name('patients.medical-history');

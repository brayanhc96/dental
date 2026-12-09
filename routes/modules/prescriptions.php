<?php

use App\Http\Controllers\PrescriptionPdfController;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

// Recetas como entidad (réplica DentalPin `prescriptions`) y catálogo de medicamentos (`medication_catalog`).
// Como en la referencia no hay entrada en el menú: las recetas se abren desde la ficha del paciente
// y el catálogo y las plantillas desde Configuración.
Volt::route('pacientes/{patient}/recetas', 'pages.prescriptions.index')
    ->middleware(['auth', 'can:prescriptions.view'])
    ->name('patients.prescriptions');

Route::get('recetas/{prescription}/pdf', PrescriptionPdfController::class)
    ->middleware(['auth', 'can:prescriptions.view'])
    ->name('prescriptions.pdf');

Volt::route('configuracion/medicamentos', 'pages.settings.medications.index')
    ->middleware(['auth', 'can:medication_catalog.view'])
    ->name('settings.medications.index');

Volt::route('configuracion/plantillas-receta', 'pages.settings.prescription-templates.index')
    ->middleware(['auth', 'can:prescriptions.write'])
    ->name('settings.prescription-templates.index');

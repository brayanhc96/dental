<?php

use App\Http\Controllers\PatientMediaController;
use Illuminate\Support\Facades\Route;

// Módulo media (réplica DentalPin `media`, 2026-12-04): la galería vive en la pestaña «Galería»
// de la ficha del paciente. Esta ruta sirve miniaturas y el visor (en línea, no como descarga).
// La descarga sigue en `patients.files.download` (routes/web.php).
Route::get('pacientes/{patient}/archivos/{file}/ver', [PatientMediaController::class, 'show'])
    ->middleware(['auth', 'can:media.documents.read'])
    ->name('patients.files.show');

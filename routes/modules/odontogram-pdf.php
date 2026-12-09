<?php

use App\Http\Controllers\OdontogramMinsaPdfController;
use Illuminate\Support\Facades\Route;

// PDF del odontograma MINSA (NTS 188-2022) de una versión concreta del paciente.
// Autorización en el controlador: clinical.view + OdontogramPolicy::view.
Route::get('pacientes/{patient}/odontograma/{odontogram}/pdf-minsa', OdontogramMinsaPdfController::class)
    ->middleware('auth')
    ->name('patients.odontogram.minsa-pdf');

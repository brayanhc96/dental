<?php

use App\Http\Controllers\ClinicalPdfController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('pacientes/{patient}/receta.pdf', [ClinicalPdfController::class, 'prescription'])
        ->name('patients.prescription.pdf');
    Route::get('pacientes/{patient}/consentimiento.pdf', [ClinicalPdfController::class, 'consent'])
        ->name('patients.consent.pdf');
});

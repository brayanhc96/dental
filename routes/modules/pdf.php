<?php

use App\Http\Controllers\ClinicalPdfController;
use App\Http\Controllers\OdontogramMinsaPdfController;
use App\Http\Controllers\PeriodontogramPdfController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('pacientes/{patient}/receta.pdf', [ClinicalPdfController::class, 'prescription'])
        ->name('patients.prescription.pdf');
    Route::get('pacientes/{patient}/consentimiento.pdf', [ClinicalPdfController::class, 'consent'])
        ->name('patients.consent.pdf');
    Route::get('pacientes/{patient}/odontograma/{odontogram}/pdf-minsa', OdontogramMinsaPdfController::class)
        ->name('patients.odontogram.minsa-pdf');
    Route::get('pacientes/{patient}/periodontograma/{snapshot}/pdf', PeriodontogramPdfController::class)
        ->name('patients.periodontogram.pdf');
});

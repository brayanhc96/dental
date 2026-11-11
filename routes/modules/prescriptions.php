<?php

use App\Http\Controllers\PrescriptionPdfController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('recetas/{prescription}/pdf', PrescriptionPdfController::class)
        ->name('prescriptions.pdf');
});

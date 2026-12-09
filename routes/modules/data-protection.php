<?php

use App\Http\Controllers\DataProtectionExportController;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

// Protección de datos personales (Ley 29733 / ARCO; réplica DentalPin `gdpr`, 2026-12-04).
// Una pantalla con pestañas por permiso (gdpr.*); el acceso se comprueba en mount().
Volt::route('proteccion-datos', 'pages.data-protection.index')
    ->middleware(['auth'])
    ->name('data-protection.index');

// Exportación de los datos del titular (acceso / portabilidad) en JSON.
Route::get('proteccion-datos/exportar/{patient}', [DataProtectionExportController::class, 'show'])
    ->middleware(['auth', 'can:gdpr.requests.read'])
    ->name('data-protection.export');

<?php

use App\Http\Controllers\AccountingExportController;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Volt::route('finanzas/exportar-contador', 'pages.accounting-export.index')
    ->middleware(['auth', 'can:accounting_export.export.read'])
    ->name('accounting-export.index');

Route::get('finanzas/exportar-contador/descargar', [AccountingExportController::class, 'run'])
    ->middleware(['auth', 'can:accounting_export.export.run'])
    ->name('accounting-export.run');

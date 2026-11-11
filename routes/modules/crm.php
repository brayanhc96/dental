<?php

use App\Http\Controllers\ReportExportController;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Volt::route('seguimiento', 'pages.recalls.index')
    ->middleware(['auth', 'can:recalls.view'])
    ->name('recalls.index');

Volt::route('reportes', 'pages.reports.index')
    ->middleware(['auth', 'can:reports.view'])
    ->name('reports.index');

Volt::route('configuracion/mensajes', 'pages.settings.messages.index')
    ->middleware(['auth', 'can:settings.manage'])
    ->name('settings.messages.index');

Volt::route('configuracion/notificaciones', 'pages.settings.notifications.index')
    ->middleware(['auth', 'can:notifications.view'])
    ->name('settings.notifications.index');

Route::get('reportes/exportar', [ReportExportController::class, 'csv'])
    ->middleware(['auth', 'can:reports.view'])
    ->name('reports.export');

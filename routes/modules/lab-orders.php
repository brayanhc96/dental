<?php

use App\Http\Controllers\LabOrderAttachmentController;
use App\Http\Controllers\LabOrderPdfController;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Volt::route('ordenes-laboratorio', 'pages.lab-orders.index')
    ->middleware(['auth', 'can:lab_orders.view'])
    ->name('lab-orders.index');

Volt::route('configuracion/laboratorios', 'pages.lab-orders.contacts')
    ->middleware(['auth', 'can:lab_orders.manage'])
    ->name('lab-orders.contacts');

Route::middleware('auth')->group(function () {
    Route::get('ordenes-laboratorio/{labOrder}.pdf', LabOrderPdfController::class)
        ->middleware('can:view,labOrder')
        ->name('lab-orders.pdf');

    Route::get('ordenes-laboratorio/{labOrder}/adjuntos/{attachment}', [LabOrderAttachmentController::class, 'download'])
        ->middleware('can:view,labOrder')
        ->name('lab-orders.attachments.download');
});

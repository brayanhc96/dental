<?php

use App\Services\PatientPortal;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

/** Portal de pacientes (M12B, MVP): guard `patient`, sin datos clínicos. */
Route::middleware('portal')->prefix('portal')->name('portal.')->group(function () {
    Route::get('/', fn () => redirect()->route('portal.home'))->name('index');

    Volt::route('acceso', 'pages.portal.login')->name('login');

    Route::post('salir', function (PatientPortal $portal) {
        $portal->signOut();

        return redirect()->route('portal.login');
    })->name('logout');

    Route::middleware('portal.auth')->group(function () {
        Volt::route('inicio', 'pages.portal.home')->name('home');
    });
});

// Entrega asistida de códigos del portal (personal con portal_codes.deliver).
Volt::route('configuracion/portal-codigos', 'pages.portal.deliveries')
    ->middleware(['auth', 'can:portal_codes.deliver'])
    ->name('portal.deliveries');

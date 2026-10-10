<?php

use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::redirect('/', '/inicio');

Route::view('inicio', 'dashboard')
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::view('profile', 'profile')
    ->middleware(['auth'])
    ->name('profile');

// Catálogo de componentes para desarrollo (referencia de UI para Cursor). Nunca en producción.
if (app()->isLocal()) {
    Volt::route('_componentes', 'pages.ui-kit')->middleware('auth')->name('ui-kit');
}

require __DIR__.'/auth.php';

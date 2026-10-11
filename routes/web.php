<?php

use App\Http\Controllers\OdontogramMinsaPdfController;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::redirect('/', '/inicio');

Route::view('inicio', 'dashboard')
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::view('profile', 'profile')
    ->middleware(['auth'])
    ->name('profile');

Volt::route('configuracion', 'pages.settings.index')->middleware('auth')->name('settings.index');
Volt::route('configuracion/equipo', 'pages.settings.team.index')->middleware('auth')->name('settings.team.index');
Volt::route('configuracion/equipo/nuevo', 'pages.settings.team.form')->middleware('auth')->name('settings.team.create');
Volt::route('configuracion/equipo/{user}/editar', 'pages.settings.team.form')->middleware('auth')->name('settings.team.edit');
Volt::route('configuracion/auditoria', 'pages.settings.audit.index')->middleware('auth')->name('settings.audit.index');

Volt::route('configuracion/servicios', 'pages.settings.services.index')
    ->middleware(['auth', 'can:services.manage'])
    ->name('settings.services.index');
Volt::route('configuracion/horarios', 'pages.settings.schedule.index')
    ->middleware(['auth', 'can:settings.manage'])
    ->name('settings.schedule.index');

Volt::route('pacientes', 'pages.patients.index')->middleware(['auth', 'can:patients.view'])->name('patients.index');
Volt::route('pacientes/nuevo', 'pages.patients.form')->middleware(['auth', 'can:patients.create'])->name('patients.create');
Volt::route('pacientes/{patient}/editar', 'pages.patients.form')->middleware(['auth', 'can:patients.update'])->name('patients.edit');
Volt::route('pacientes/{patient}', 'pages.patients.show')->middleware(['auth', 'can:patients.view'])->name('patients.show');

// Permiso de agenda (view_own o view_all) se valida en mount(): un rol puede tener solo uno de los dos.
Volt::route('agenda', 'pages.appointments.index')->middleware('auth')->name('appointments.index');

Volt::route('patients/{patient}/clinical', 'pages.patients.clinical')
    ->middleware(['auth', 'can:clinical.view'])
    ->name('patients.clinical');

Volt::route('pacientes/{patient}/odontograma', 'pages.patients.odontogram')
    ->middleware(['auth', 'can:clinical.view'])
    ->name('patients.odontogram');

Route::get('pacientes/{patient}/odontograma/{odontogram}/pdf-minsa', OdontogramMinsaPdfController::class)
    ->middleware(['auth', 'can:clinical.view'])
    ->name('patients.odontogram.minsa-pdf');

require __DIR__.'/modules/cashier.php';
require __DIR__.'/modules/waiting-room.php';

// Catálogo de componentes para desarrollo (referencia de UI para Cursor). Nunca en producción.
if (app()->isLocal()) {
    Volt::route('_componentes', 'pages.ui-kit')->middleware('auth')->name('ui-kit');
}

require __DIR__.'/auth.php';

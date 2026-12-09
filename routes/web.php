<?php

use App\Http\Controllers\PatientFileController;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::redirect('/', '/inicio');

// Inicio (Oleada 5): tarjetas reales de hoy, próximas citas y saldo; antes era un empty state.
Volt::route('inicio', 'pages.home.index')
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

Route::view('reservar', 'public.reserva')->name('public.booking');

Volt::route('solicitudes', 'pages.appointments.requests')->middleware('auth')->name('appointments.requests');

Volt::route('patients/{patient}/clinical', 'pages.patients.clinical')
    ->middleware(['auth', 'can:clinical.view'])
    ->name('patients.clinical');

Volt::route('pacientes/{patient}/odontograma', 'pages.patients.odontogram')
    ->middleware(['auth']) // autorización en mount() con PatientPolicy::viewOdontogram
    ->name('patients.odontogram');

// Archivos clínicos (Oleada 7): descarga con historia clínica y clínica del paciente.
Route::get('pacientes/{patient}/archivos/{file}', [PatientFileController::class, 'download'])->middleware('auth')->name('patients.files.download');

// Registrar atención (F1-20): solo odontólogo/admin escriben (ClinicalNoteService y viewClinical).
Volt::route('citas/{appointment}/atencion', 'pages.appointments.attend')->middleware('auth')->name('appointments.attend');

require __DIR__.'/modules/cashier.php';
require __DIR__.'/modules/expenses.php';
require __DIR__.'/modules/treasury.php';
require __DIR__.'/modules/inventory.php';
require __DIR__.'/modules/lab-orders.php';
require __DIR__.'/modules/suppliers.php';
require __DIR__.'/modules/purchase-orders.php';
require __DIR__.'/modules/prescriptions.php';
require __DIR__.'/modules/budget.php';
require __DIR__.'/modules/waiting-room.php';
require __DIR__.'/modules/media.php';
require __DIR__.'/modules/notifications.php';
require __DIR__.'/modules/patients-clinical.php';
require __DIR__.'/modules/agenda.php';
require __DIR__.'/modules/periodontogram.php';
require __DIR__.'/modules/orthodontics.php';
require __DIR__.'/modules/data-protection.php';
require __DIR__.'/modules/activity-journal.php';
require __DIR__.'/modules/leads.php';
require __DIR__.'/modules/patient-segments-relationships.php';
require __DIR__.'/modules/medical-reference.php';
require __DIR__.'/modules/staff.php';
require __DIR__.'/modules/migration-import.php';
require __DIR__.'/modules/accounting-export.php';

// Catálogo de componentes para desarrollo (referencia de UI para Cursor). Nunca en producción.
if (app()->isLocal()) {
    Volt::route('_componentes', 'pages.ui-kit')->middleware('auth')->name('ui-kit');
}

require __DIR__.'/modules/pdf.php';
require __DIR__.'/modules/odontogram-pdf.php';
require __DIR__.'/modules/crm.php';
require __DIR__.'/modules/portal.php';
require __DIR__.'/auth.php';

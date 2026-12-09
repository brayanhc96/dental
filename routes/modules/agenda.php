<?php

use App\Http\Controllers\AgendaExportController;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

// Agenda (réplica DentalPin `agenda`): exportar una cita a .ics y QR de llegada del paciente.
// Autorización fina con AppointmentPolicy (view para .ics, transition para el QR).
Route::middleware(['auth'])->group(function () {
    Route::get('agenda/citas/{appointment}/cita.ics', [AgendaExportController::class, 'ics'])
        ->whereNumber('appointment')
        ->name('agenda.appointments.ics');

    Route::get('agenda/citas/{appointment}/qr-llegada.svg', [AgendaExportController::class, 'checkinQr'])
        ->whereNumber('appointment')
        ->name('agenda.appointments.checkin-qr');
});

// Página pública del paciente: el código QR es la autorización (15 min). El canje ocurre por POST
// de Livewire al cargar (no en el GET), para que vistas previas de enlaces no registren la llegada.
Volt::route('p/llegada/{token}', 'pages.agenda.checkin')
    ->middleware('throttle:30,1')
    ->where('token', '[A-Za-z0-9_\-]+\.[A-Za-z0-9_\-]+')
    ->name('agenda.checkin.public');

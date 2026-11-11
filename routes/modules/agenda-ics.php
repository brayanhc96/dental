<?php

use App\Http\Controllers\AppointmentCheckInController;
use App\Http\Controllers\AppointmentIcsController;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

// ICS por cita (sesión) y feed por profesional (token secreto, revocable, sin sesión).
Route::get('citas/{appointment}/ics', [AppointmentIcsController::class, 'appointment'])
    ->middleware('auth')->name('appointments.ics');
Route::get('agenda/feed/{token}.ics', [AppointmentIcsController::class, 'feed'])
    ->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:60,1')->name('appointments.feed');

Volt::route('agenda/calendarios', 'pages.appointments.feeds')
    ->middleware(['auth', 'can:agenda.feeds.manage'])->name('appointments.feeds');
Route::post('agenda/calendarios', [AppointmentIcsController::class, 'storeToken'])
    ->middleware(['auth', 'can:agenda.feeds.manage'])->name('appointments.feeds.store');
Route::delete('agenda/calendarios/{token}', [AppointmentIcsController::class, 'revokeToken'])
    ->middleware(['auth', 'can:agenda.feeds.manage'])->name('appointments.feeds.revoke');

// Check-in por QR.
Route::get('citas/{appointment}/qr', [AppointmentCheckInController::class, 'show'])
    ->middleware('auth')->name('appointments.qr');
Route::get('citas/{appointment}/checkin', [AppointmentCheckInController::class, 'scan'])
    ->middleware(['auth', 'signed'])->name('appointments.checkin');

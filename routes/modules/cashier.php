<?php

use Livewire\Volt\Volt;

Volt::route('finanzas/caja', 'pages.cash.session')
    ->middleware(['auth', 'can:cash.open_close'])
    ->name('cash.session');

Volt::route('pacientes/{patient}/cobro', 'pages.patients.payment')
    ->middleware(['auth', 'can:payments.create'])
    ->name('patients.payment');

Volt::route('finanzas/cobros', 'pages.payments.index')
    ->middleware(['auth', 'can:payments.view'])
    ->name('payments.index');

Volt::route('finanzas/cobros/{payment}/recibo', 'pages.payments.receipt')
    ->middleware(['auth', 'can:view,payment'])
    ->name('payments.receipt');

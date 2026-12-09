<?php

use Livewire\Volt\Volt;

Volt::route('finanzas/tesoreria', 'pages.treasury.index')
    ->middleware(['auth', 'can:treasury.read'])
    ->name('treasury.index');

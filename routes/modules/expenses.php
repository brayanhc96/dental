<?php

use Livewire\Volt\Volt;

Volt::route('finanzas/gastos', 'pages.expenses.index')
    ->middleware(['auth', 'can:expenses.view'])
    ->name('expenses.index');

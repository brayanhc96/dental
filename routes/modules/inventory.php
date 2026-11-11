<?php

use Livewire\Volt\Volt;

Volt::route('inventario', 'pages.inventory.index')
    ->middleware(['auth', 'can:inventory.view'])
    ->name('inventory.index');

Volt::route('inventario/{item}/kardex', 'pages.inventory.kardex')
    ->middleware(['auth', 'can:inventory.view'])
    ->name('inventory.kardex');

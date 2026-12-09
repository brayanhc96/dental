<?php

use Livewire\Volt\Volt;

Volt::route('inventario', 'pages.inventory.index')
    ->middleware(['auth', 'can:inventory.view'])
    ->name('inventory.index');

Volt::route('inventario/insumos-por-tratamiento', 'pages.inventory.consumables')
    ->middleware(['auth', 'can:treatment_consumables.view'])
    ->name('inventory.consumables');

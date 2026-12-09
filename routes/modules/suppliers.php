<?php

use Livewire\Volt\Volt;

// Proveedores (réplica DentalPin `suppliers`) y precios por insumo (`supplier_items`).
Volt::route('proveedores', 'pages.suppliers.index')
    ->middleware(['auth', 'can:suppliers.view'])
    ->name('suppliers.index');

Volt::route('proveedores/precios', 'pages.suppliers.items')
    ->middleware(['auth', 'can:supplier_items.view'])
    ->name('suppliers.items');

<?php

use Livewire\Volt\Volt;

// Órdenes de laboratorio (réplica DentalPin `lab_orders`) y directorio de contactos (`contacts`).
Volt::route('laboratorio', 'pages.lab-orders.index')
    ->middleware(['auth', 'can:lab_orders.view'])
    ->name('lab-orders.index');

Volt::route('laboratorio/contactos', 'pages.lab-orders.contacts')
    ->middleware(['auth', 'can:contacts.view'])
    ->name('contacts.index');

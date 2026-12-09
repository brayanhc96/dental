<?php

use Livewire\Volt\Volt;

// Captación de prospectos (réplica DentalPin `leads`): bandeja y configuración del formulario web.
Volt::route('prospectos', 'pages.leads.index')
    ->middleware(['auth', 'can:leads.read'])
    ->name('leads.index');

Volt::route('configuracion/formulario-web', 'pages.settings.leads.index')
    ->middleware(['auth', 'can:leads.settings.read'])
    ->name('settings.leads.index');

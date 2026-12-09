<?php

use Livewire\Volt\Volt;

// Referencias médicas (réplica DentalPin `medical_reference`): listas, interacciones y contraindicaciones.
Volt::route('configuracion/referencias-medicas', 'pages.settings.medical-reference.index')
    ->middleware(['auth', 'can:medical_reference.read'])
    ->name('settings.medical-reference.index');

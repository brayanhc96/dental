<?php

use Livewire\Volt\Volt;

// Diario de actividad (réplica DentalPin `activity_journal`): solo lectura, append-only.
Volt::route('configuracion/actividad', 'pages.activity-journal.index')
    ->middleware(['auth', 'can:activity_journal.read'])
    ->name('activity-journal.index');

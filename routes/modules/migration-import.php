<?php

use Livewire\Volt\Volt;

Volt::route('configuracion/importar-pacientes', 'pages.migration-import.index')
    ->middleware(['auth', 'can:migration_import.job.read'])
    ->name('migration-import.index');

<?php

use Livewire\Volt\Volt;

// Notificaciones por correo (réplica DentalPin `notifications` + `recall_reminders`): ajustes y registro de envíos.
Volt::route('configuracion/notificaciones', 'pages.settings.notifications.index')
    ->middleware(['auth', 'can:notifications.settings.read'])
    ->name('settings.notifications.index');

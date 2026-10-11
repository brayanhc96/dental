<?php

use Livewire\Volt\Volt;

Volt::route('sala-espera', 'pages.waiting-room.panel')
    ->middleware(['auth'])
    ->name('waiting-room.panel');

Volt::route('configuracion/pantallas-tv', 'pages.settings.display-screens.index')
    ->middleware(['auth', 'can:display_screens.manage'])
    ->name('settings.display-screens.index');

Volt::route('configuracion/pantallas-tv/nueva', 'pages.settings.display-screens.form')
    ->middleware(['auth', 'can:display_screens.manage'])
    ->name('settings.display-screens.create');

Volt::route('configuracion/pantallas-tv/{displayScreen}/editar', 'pages.settings.display-screens.form')
    ->middleware(['auth', 'can:display_screens.manage'])
    ->name('settings.display-screens.edit');

Volt::route('tv/{code}', 'pages.display.screen')
    ->middleware('display.token')
    ->name('display.screen');

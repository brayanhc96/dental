<?php

use Livewire\Volt\Volt;

// Personal (réplica DentalPin `staff_tasks` + `staff_attendance`): tablero de tareas del equipo y asistencia.
Volt::route('tareas', 'pages.staff-tasks.index')
    ->middleware(['auth', 'can:staff_tasks.read'])
    ->name('staff-tasks.index');

Volt::route('asistencia', 'pages.staff-attendance.index')
    ->middleware(['auth', 'can:staff_attendance.read'])
    ->name('staff-attendance.index');

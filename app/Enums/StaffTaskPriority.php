<?php

namespace App\Enums;

/** Prioridad de una tarea del equipo (réplica DentalPin `staff_tasks`). */
enum StaffTaskPriority: string
{
    case Low = 'low';
    case Normal = 'normal';
    case High = 'high';

    public function label(): string
    {
        return match ($this) {
            self::Low => 'Baja',
            self::Normal => 'Normal',
            self::High => 'Alta',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Low => 'mute',
            self::Normal => 'info',
            self::High => 'danger',
        };
    }
}

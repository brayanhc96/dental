<?php

namespace App\Enums;

enum ScheduleExceptionType: string
{
    case Holiday = 'holiday';
    case Vacation = 'vacation';
    case Block = 'block';
    case ReducedHours = 'reduced_hours';

    public function label(): string
    {
        return match ($this) {
            self::Holiday => 'Feriado',
            self::Vacation => 'Vacaciones',
            self::Block => 'Bloqueo',
            self::ReducedHours => 'Horario reducido',
        };
    }
}

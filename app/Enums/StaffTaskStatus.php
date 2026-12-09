<?php

namespace App\Enums;

/**
 * Estados de una tarea del equipo (réplica DentalPin `staff_tasks`).
 * abierta → tomada → hecha; cancelada como salida. «Hecha» es final; «cancelada» puede reabrirse.
 */
enum StaffTaskStatus: string
{
    case Open = 'open';
    case Claimed = 'claimed';
    case Done = 'done';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Abierta',
            self::Claimed => 'Tomada',
            self::Done => 'Hecha',
            self::Cancelled => 'Cancelada',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Open => 'info',
            self::Claimed => 'warn',
            self::Done => 'ok',
            self::Cancelled => 'mute',
        };
    }

    /**
     * Movimientos permitidos desde este estado.
     *
     * @return list<self>
     */
    public function next(): array
    {
        return match ($this) {
            self::Open => [self::Claimed, self::Done, self::Cancelled],
            self::Claimed => [self::Done, self::Cancelled, self::Open],
            self::Done => [],
            self::Cancelled => [self::Open],
        };
    }

    public function canMoveTo(self $to): bool
    {
        return in_array($to, $this->next(), true);
    }
}

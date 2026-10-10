<?php

namespace App\Enums;

enum AppointmentStatus: string
{
    case Requested = 'requested';
    case Scheduled = 'scheduled';
    case Confirmed = 'confirmed';
    case Waiting = 'waiting';
    case InChair = 'in_chair';
    case Completed = 'completed';
    case NoShow = 'no_show';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'Solicitud',
            self::Scheduled => 'Programada',
            self::Confirmed => 'Confirmada',
            self::Waiting => 'En espera',
            self::InChair => 'En atención',
            self::Completed => 'Atendida',
            self::NoShow => 'No asistió',
            self::Cancelled => 'Cancelada',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Requested => 'info',
            self::Scheduled => 'accent',
            self::Confirmed => 'ok',
            self::Waiting => 'warn',
            self::InChair => 'accent',
            self::Completed => 'ok',
            self::NoShow => 'danger',
            self::Cancelled => 'mute',
        };
    }

    /**
     * @return list<self>
     */
    public static function blocking(): array
    {
        return [
            self::Requested,
            self::Scheduled,
            self::Confirmed,
            self::Waiting,
            self::InChair,
            self::Completed,
        ];
    }

    public function canTransitionTo(self $to): bool
    {
        return match ($this) {
            self::Requested => in_array($to, [self::Scheduled, self::Confirmed, self::Cancelled], true),
            self::Scheduled => in_array($to, [self::Confirmed, self::Waiting, self::NoShow, self::Cancelled], true),
            self::Confirmed => in_array($to, [self::Waiting, self::NoShow, self::Cancelled], true),
            self::Waiting => in_array($to, [self::InChair, self::Cancelled], true),
            self::InChair => $to === self::Completed,
            self::Completed, self::NoShow, self::Cancelled => false,
        };
    }
}

<?php

namespace App\Enums;

enum RecallStatus: string
{
    case Pending = 'pending';
    case ContactedNoAnswer = 'contacted_no_answer';
    case ContactedScheduled = 'contacted_scheduled';
    case ContactedDeclined = 'contacted_declined';
    case Done = 'done';
    case Cancelled = 'cancelled';
    case NeedsReview = 'needs_review';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendiente',
            self::ContactedNoAnswer => 'Sin respuesta',
            self::ContactedScheduled => 'Cita agendada',
            self::ContactedDeclined => 'Rechazó',
            self::Done => 'Hecho',
            self::Cancelled => 'Cancelado',
            self::NeedsReview => 'Revisar',
        };
    }

    /** @return list<self> */
    public static function active(): array
    {
        return [self::Pending, self::ContactedNoAnswer, self::ContactedScheduled];
    }

    /** @return list<self> */
    public static function autoLinkable(): array
    {
        return [self::Pending, self::ContactedNoAnswer];
    }
}

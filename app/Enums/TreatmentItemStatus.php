<?php

namespace App\Enums;

enum TreatmentItemStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Done = 'done';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Por hacer',
            self::Accepted => 'Aceptado',
            self::Done => 'Hecho',
        };
    }
}

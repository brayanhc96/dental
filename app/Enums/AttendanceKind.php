<?php

namespace App\Enums;

/** Tipo de marcación del personal (réplica DentalPin `staff_attendance`). */
enum AttendanceKind: string
{
    case In = 'in';
    case Out = 'out';

    public function label(): string
    {
        return match ($this) {
            self::In => 'Entrada',
            self::Out => 'Salida',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::In => 'ok',
            self::Out => 'mute',
        };
    }
}

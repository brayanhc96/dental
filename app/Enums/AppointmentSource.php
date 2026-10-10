<?php

namespace App\Enums;

enum AppointmentSource: string
{
    case Staff = 'staff';
    case Phone = 'phone';
    case Whatsapp = 'whatsapp';
    case WalkIn = 'walk_in';
    case Online = 'online';
    case Portal = 'portal';

    public function label(): string
    {
        return match ($this) {
            self::Staff => 'Recepción',
            self::Phone => 'Teléfono',
            self::Whatsapp => 'WhatsApp',
            self::WalkIn => 'Llegó sin cita',
            self::Online => 'Web',
            self::Portal => 'Portal',
        };
    }
}

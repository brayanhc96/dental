<?php

namespace App\Enums;

enum RecallChannel: string
{
    case Phone = 'phone';
    case Whatsapp = 'whatsapp';
    case Sms = 'sms';
    case Email = 'email';

    public function label(): string
    {
        return match ($this) {
            self::Phone => 'Teléfono',
            self::Whatsapp => 'WhatsApp',
            self::Sms => 'SMS',
            self::Email => 'Correo',
        };
    }
}

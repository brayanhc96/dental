<?php

namespace App\Enums;

enum RecallOutcome: string
{
    case NoAnswer = 'no_answer';
    case Voicemail = 'voicemail';
    case Scheduled = 'scheduled';
    case Declined = 'declined';
    case WrongNumber = 'wrong_number';

    public function label(): string
    {
        return match ($this) {
            self::NoAnswer => 'No contestó',
            self::Voicemail => 'Buzón',
            self::Scheduled => 'Agendó',
            self::Declined => 'Rechazó',
            self::WrongNumber => 'Número errado',
        };
    }
}

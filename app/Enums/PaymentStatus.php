<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Valid = 'valid';
    case Voided = 'voided';
}

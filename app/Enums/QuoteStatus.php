<?php

namespace App\Enums;

enum QuoteStatus: string
{
    case Draft = 'draft';
    case Accepted = 'accepted';
    case Cancelled = 'cancelled';
}

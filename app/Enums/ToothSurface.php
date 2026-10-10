<?php

namespace App\Enums;

enum ToothSurface: string
{
    case Mesial = 'M';
    case Distal = 'D';
    case Vestibular = 'V';
    case Lingual = 'L';
    case Occlusal = 'O';
}

<?php

namespace App\Enums;

enum FindingOrigin: string
{
    case Tooth = 'tooth';
    case Surface = 'surface';
    case Range = 'range';
    case Between = 'between';
    case Arch = 'arch';
    case Pencil = 'pencil';
    case Auto = 'auto';
}

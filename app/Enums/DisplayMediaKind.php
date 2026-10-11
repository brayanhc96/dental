<?php

namespace App\Enums;

enum DisplayMediaKind: string
{
    case Image = 'image';
    case Video = 'video';
    case Youtube = 'youtube';
    case Embed = 'embed';
}

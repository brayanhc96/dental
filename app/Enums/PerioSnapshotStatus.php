<?php

namespace App\Enums;

/** Estado de una sesión del periodontograma: borrador editable o cerrada (inmutable). */
enum PerioSnapshotStatus: string
{
    case Draft = 'draft';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Borrador en curso',
            self::Closed => 'Sesión cerrada',
        };
    }

    /** Color para <x-badge-status>. */
    public function color(): string
    {
        return match ($this) {
            self::Draft => 'info',
            self::Closed => 'ok',
        };
    }
}

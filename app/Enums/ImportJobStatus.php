<?php

namespace App\Enums;

/** Estados de un trabajo de importación (mismo ciclo que DentalPin, sin pasos de cifrado ni mapeo de catálogo). */
enum ImportJobStatus: string
{
    case Uploaded = 'uploaded';
    case Validated = 'validated';
    case Executing = 'executing';
    case Completed = 'completed';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Uploaded => 'Subido',
            self::Validated => 'Validado',
            self::Executing => 'Importando',
            self::Completed => 'Completado',
            self::Failed => 'Error',
        };
    }

    /** Tono para <x-badge-status> (ok, warn, danger, mute). */
    public function color(): string
    {
        return match ($this) {
            self::Completed => 'ok',
            self::Failed => 'danger',
            self::Validated, self::Executing => 'warn',
            self::Uploaded => 'mute',
        };
    }
}

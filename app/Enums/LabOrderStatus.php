<?php

namespace App\Enums;

/**
 * Ciclo de una orden de laboratorio, como DentalPin: enviada → en proceso → lista → recibida, o cancelada.
 * Igual que la referencia, el estado se puede cambiar libremente desde el listado (sin transiciones bloqueadas).
 */
enum LabOrderStatus: string
{
    case Sent = 'sent';
    case InProgress = 'in_progress';
    case Ready = 'ready';
    case Received = 'received';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Sent => 'Enviada',
            self::InProgress => 'En proceso',
            self::Ready => 'Lista para recoger',
            self::Received => 'Recibida',
            self::Cancelled => 'Cancelada',
        };
    }

    /** Clave de color para <x-badge-status>. */
    public function color(): string
    {
        return match ($this) {
            self::Sent => 'info',
            self::InProgress => 'warn',
            self::Ready => 'accent',
            self::Received => 'ok',
            self::Cancelled => 'mute',
        };
    }

    /** Sigue en manos del laboratorio (cuenta para «pendientes» y «atrasadas»). */
    public function isOpen(): bool
    {
        return in_array($this, [self::Sent, self::InProgress, self::Ready], true);
    }
}

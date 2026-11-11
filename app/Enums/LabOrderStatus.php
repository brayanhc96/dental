<?php

namespace App\Enums;

enum LabOrderStatus: string
{
    case Draft = 'draft';
    case Sent = 'sent';
    case InProgress = 'in_progress';
    case Received = 'received';
    case Installed = 'installed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Borrador',
            self::Sent => 'Enviada',
            self::InProgress => 'En proceso',
            self::Received => 'Recibida',
            self::Installed => 'Instalada',
            self::Cancelled => 'Cancelada',
        };
    }

    /** @return list<self> */
    public static function open(): array
    {
        return [self::Draft, self::Sent, self::InProgress];
    }

    /** @return list<self> */
    public static function tracking(): array
    {
        return [self::Sent, self::InProgress];
    }
}

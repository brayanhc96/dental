<?php

namespace App\Enums;

enum ExternalContactType: string
{
    case Lab = 'lab';
    case Supplier = 'supplier';
    case Delegate = 'delegate';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Lab => 'Laboratorio',
            self::Supplier => 'Proveedor',
            self::Delegate => 'Delegado',
            self::Other => 'Otro',
        };
    }
}

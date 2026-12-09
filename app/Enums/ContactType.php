<?php

namespace App\Enums;

/** Tipo de contacto externo (mismos cuatro que DentalPin). */
enum ContactType: string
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
            self::Delegate => 'Representante comercial',
            self::Other => 'Otro',
        };
    }
}

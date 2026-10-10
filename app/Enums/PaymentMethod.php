<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case Yape = 'yape';
    case Plin = 'plin';
    case Transfer = 'transfer';
    case Card = 'card';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Efectivo',
            self::Yape => 'Yape',
            self::Plin => 'Plin',
            self::Transfer => 'Transferencia',
            self::Card => 'Tarjeta',
            self::Other => 'Otro',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Cash => '#0891B2',
            self::Yape => '#7B2CBF',
            self::Plin => '#14B8A6',
            self::Transfer => '#C27803',
            self::Card => '#3B5BDB',
            self::Other => '#94A3B8',
        };
    }

    public function requiresReference(): bool
    {
        return match ($this) {
            self::Cash, self::Other => false,
            default => true,
        };
    }

    public function requiresOpenCashSession(): bool
    {
        return $this === self::Cash;
    }
}

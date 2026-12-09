<?php

namespace App\Enums;

/** Categoría de un artículo de inventario (mismas cuatro que DentalPin). */
enum InventoryCategory: string
{
    case Consumables = 'consumables';
    case Equipment = 'equipment';
    case Office = 'office';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Consumables => 'Consumibles',
            self::Equipment => 'Equipamiento',
            self::Office => 'Oficina',
            self::Other => 'Otro',
        };
    }
}

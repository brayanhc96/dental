<?php

namespace App\Enums;

/** Rubros de gasto del consultorio (egresos que no son compras de un paciente). */
enum ExpenseCategory: string
{
    case Supplies = 'supplies';
    case Laboratory = 'laboratory';
    case Rent = 'rent';
    case Utilities = 'utilities';
    case Payroll = 'payroll';
    case Equipment = 'equipment';
    case Marketing = 'marketing';
    case Taxes = 'taxes';
    case Insurance = 'insurance';
    case Maintenance = 'maintenance';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Supplies => 'Insumos y materiales',
            self::Laboratory => 'Laboratorio dental',
            self::Rent => 'Alquiler',
            self::Utilities => 'Servicios (luz, agua, internet)',
            self::Payroll => 'Sueldos y honorarios',
            self::Equipment => 'Equipos',
            self::Marketing => 'Publicidad',
            self::Taxes => 'Impuestos y tributos',
            self::Insurance => 'Seguros',
            self::Maintenance => 'Mantenimiento y reparaciones',
            self::Other => 'Otros',
        };
    }
}

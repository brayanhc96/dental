<?php

namespace App\Enums;

/**
 * Tipo de vínculo familiar (DentalPin `patient_relationships`). La etiqueta inversa se calcula al leer, no se guarda.
 */
enum PatientRelationshipType: string
{
    case Parent = 'parent';
    case Child = 'child';
    case Spouse = 'spouse';
    case Sibling = 'sibling';
    case Guardian = 'guardian';
    case Ward = 'ward';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Parent => 'Padre/Madre',
            self::Child => 'Hijo/a',
            self::Spouse => 'Cónyuge',
            self::Sibling => 'Hermano/a',
            self::Guardian => 'Tutor/a',
            self::Ward => 'Tutelado/a',
            self::Other => 'Otro',
        };
    }

    public function inverse(): self
    {
        return match ($this) {
            self::Parent => self::Child,
            self::Child => self::Parent,
            self::Guardian => self::Ward,
            self::Ward => self::Guardian,
            self::Spouse, self::Sibling, self::Other => $this,
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

<?php

namespace App\Support;

/**
 * Catálogos iniciales de chips de ortodoncia (los mismos de la referencia DentalPin). Se copian a
 * `ortho_settings` de cada clínica la primera vez que se usan; luego la clínica los edita libremente.
 * Los procedimientos se guardan por clave; los que la clínica agregue se muestran tal como se escribieron.
 */
final class OrthoCatalog
{
    /** @var list<string> */
    public const WIRES = [
        'NiTi .012',
        'NiTi .014',
        'NiTi .016',
        'NiTi .018',
        'NiTi .016x.022',
        'NiTi .017x.025',
        'NiTi .019x.025',
        'Steel .016',
        'Steel .018',
        'Steel .017x.025',
        'Steel .019x.025',
        'TMA .017x.025',
        'Braided',
    ];

    /** @var array<string, string> */
    public const PROCEDURES = [
        'power_chain' => 'Cadeneta',
        'elastics_class_2' => 'Elásticos clase II',
        'elastics_class_3' => 'Elásticos clase III',
        'niti_open_coil' => 'Resorte abierto NiTi',
        'metal_ligature' => 'Ligadura metálica',
        'ligature_change' => 'Cambio de ligaduras',
        'button_attachment' => 'Botón / attachment',
        'ipr' => 'Stripping (IPR)',
        'bite_turbos' => 'Topes de mordida',
        'bracket_rebonding' => 'Recementado de bracket',
        'expander_activation' => 'Activación de expansor',
        'band_placement' => 'Colocación de bandas',
        'bracket_removal' => 'Retiro de brackets',
        'retainer_placement' => 'Colocación de retenedor',
    ];

    /** Semanas al próximo control que ofrece la pantalla (como la referencia). */
    public const NEXT_WEEKS = [3, 4, 6, 8];

    public static function procedureLabel(string $key): string
    {
        return self::PROCEDURES[$key] ?? $key;
    }
}

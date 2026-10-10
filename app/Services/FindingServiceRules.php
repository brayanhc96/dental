<?php

namespace App\Services;

use App\Models\OdontogramFinding;

/**
 * Regla hallazgo MINSA → código de servicio del catálogo.
 * Sin regla, el presupuesto admite un ítem manual.
 */
final class FindingServiceRules
{
    public function serviceCode(OdontogramFinding $finding): ?string
    {
        return match ($finding->finding_code) {
            'lesion_caries' => match ($finding->abbreviation) {
                'CE' => 'OPE-RS',
                'CD' => 'OPE-RC',
                'CDP' => 'END-GEN',
                default => null,
            },
            'extraccion_indicada' => 'CIR-EXO',
            default => null,
        };
    }
}

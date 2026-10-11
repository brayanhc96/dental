<?php

namespace App\Support;

use App\Enums\FindingCondition;
use App\Models\OdontogramFinding;
use App\Models\Service;
use App\Services\PriceResolver;
use Illuminate\Support\Collection;

/**
 * Borrador de presupuesto desde hallazgos en rojo (hasta F1-18).
 *
 * shortcut: mapeo fijo finding→servicio, ampliar cuando exista catálogo clínico enlazado al MINSA.
 */
final class OdontogramBudgetPreview
{
    /** @var array<string, string> */
    private const SERVICE_FOR_FINDING = [
        'lesion_caries' => 'OPE-RC',
        'restauracion_definitiva' => 'OPE-CAMB',
        'restauracion_temporal' => 'OPE-CAMB',
        'pieza_ausente' => 'CIR-EXO',
        'tratamiento_conductos' => 'END-GEN',
        'pulpotomia' => 'END-PUL',
        'corona' => 'PRO-COR',
        'corona_temporal' => 'PRO-COR',
        'sellantes' => 'PRE-SEL',
        'fractura' => 'OPE-RC',
        'remanente_radicular' => 'CIR-EXO-RR',
    ];

    /**
     * @param  Collection<int, OdontogramFinding>  $findings
     * @return list<array{label: string, detail: string, amount: ?string, amount_raw: ?float}>
     */
    public static function lines(Collection $findings, ?int $clinicId, PriceResolver $prices): array
    {
        $lines = [];

        foreach ($findings as $finding) {
            if (! self::countsForBudget($finding)) {
                continue;
            }

            $serviceCode = self::SERVICE_FOR_FINDING[$finding->finding_code] ?? null;
            $service = $serviceCode !== null && $clinicId !== null
                ? Service::query()->where('clinic_id', $clinicId)->where('code', $serviceCode)->first()
                : null;

            $money = $service !== null ? $prices->for($service) : null;
            $place = OdontogramCanvas::describeFinding($finding);

            $lines[] = [
                'label' => ($finding->catalog?->name ?? $finding->finding_code)
                    .($service !== null ? ' · '.$service->name : ''),
                'detail' => $place,
                'amount' => $money !== null ? 'S/ '.(string) $money : null,
                'amount_raw' => $money !== null ? (float) (string) $money : null,
            ];
        }

        return $lines;
    }

    /**
     * @param  list<array{amount_raw: ?float}>  $lines
     */
    public static function total(array $lines): ?float
    {
        $sum = 0.0;
        $has = false;

        foreach ($lines as $line) {
            if ($line['amount_raw'] === null) {
                continue;
            }

            $has = true;
            $sum += $line['amount_raw'];
        }

        return $has ? $sum : null;
    }

    /**
     * @return list<string>
     */
    public static function findingCodesForService(Service $service): array
    {
        $codes = [];

        foreach (self::SERVICE_FOR_FINDING as $findingCode => $serviceCode) {
            if ($serviceCode === $service->code) {
                $codes[] = $findingCode;
            }
        }

        return $codes;
    }

    /**
     * @return array{finding_code: string, abbreviation: ?string}|null
     */
    public static function resultFindingForService(?Service $service): ?array
    {
        if ($service === null) {
            return null;
        }

        if (filled($service->result_finding_code)) {
            return [
                'finding_code' => (string) $service->result_finding_code,
                'abbreviation' => $service->result_abbreviation,
            ];
        }

        return match ($service->code) {
            'OPE-RS', 'OPE-RC', 'OPE-CAMB' => ['finding_code' => 'restauracion_definitiva', 'abbreviation' => 'R'],
            'END-GEN', 'END-PUL', 'END-PEC', 'END-RET' => ['finding_code' => 'tratamiento_conductos', 'abbreviation' => 'TC'],
            'CIR-EXO', 'CIR-EXO-RR', 'CIR-TER' => ['finding_code' => 'pieza_ausente', 'abbreviation' => 'DEX'],
            'PRE-SEL' => ['finding_code' => 'sellantes', 'abbreviation' => 'S'],
            'PRO-COR' => ['finding_code' => 'corona', 'abbreviation' => 'CT'],
            default => null,
        };
    }

    private static function countsForBudget(OdontogramFinding $finding): bool
    {
        if ($finding->condition === FindingCondition::Good) {
            return false;
        }

        if ($finding->condition === FindingCondition::Bad) {
            return true;
        }

        return $finding->catalog?->color_rule === 'siempre_rojo';
    }
}

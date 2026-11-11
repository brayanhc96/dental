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
        $billable = $findings->filter(fn (OdontogramFinding $finding): bool => self::countsForBudget($finding));
        $codes = $billable
            ->map(fn (OdontogramFinding $finding): ?string => self::SERVICE_FOR_FINDING[$finding->finding_code] ?? null)
            ->filter()
            ->unique()
            ->values()
            ->all();

        // Una sola consulta para todos los servicios (evita N+1 por hallazgo).
        $services = $clinicId !== null && $codes !== []
            ? Service::query()->where('clinic_id', $clinicId)->whereIn('code', $codes)->get()->keyBy('code')
            : collect();

        foreach ($billable as $finding) {
            $serviceCode = self::SERVICE_FOR_FINDING[$finding->finding_code] ?? null;
            $service = $serviceCode !== null ? $services->get($serviceCode) : null;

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

    private static function countsForBudget(OdontogramFinding $finding): bool
    {
        if ($finding->voided_at !== null || $finding->resolved_at !== null) {
            return false;
        }

        if ($finding->condition === FindingCondition::Good) {
            return false;
        }

        if ($finding->condition === FindingCondition::Bad) {
            return true;
        }

        return $finding->catalog?->color_rule === 'siempre_rojo';
    }

    /** @return list<string> */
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
     * Hallazgo azul a registrar al cerrar un ítem del plan (sync con odontograma).
     *
     * @return array{finding_code: string, abbreviation: string}|null
     */
    public static function resultFindingForService(?Service $service): ?array
    {
        if ($service === null) {
            return null;
        }

        return match ($service->code) {
            'OPE-RS', 'OPE-RC', 'OPE-CAMB' => ['finding_code' => 'restauracion_definitiva', 'abbreviation' => 'R'],
            'CIR-EXO', 'CIR-EXO-RR' => ['finding_code' => 'pieza_ausente', 'abbreviation' => 'DEX'],
            'END-GEN' => ['finding_code' => 'tratamiento_conductos', 'abbreviation' => 'TC'],
            'END-PUL' => ['finding_code' => 'pulpotomia', 'abbreviation' => 'PP'],
            'PRO-COR' => ['finding_code' => 'corona', 'abbreviation' => 'CM'],
            'PRE-SEL' => ['finding_code' => 'sellantes', 'abbreviation' => 'S'],
            default => null,
        };
    }
}

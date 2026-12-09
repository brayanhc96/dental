<?php

namespace App\Reports;

use App\Enums\PatientStatus;
use App\Enums\Sex;
use App\Models\Appointment;
use App\Models\Patient;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;

/**
 * Estadísticas de pacientes (familia `reports.patient_stats.read` de DentalPin).
 * Demografía = foto actual sin archivados; edad, sexo y zona (distrito) con su tramo «Sin dato»
 * explícito (nunca se adivina). Frecuencia de visitas en el rango: «nuevo» = sin citas válidas antes
 * del rango; «recurrente» = con alguna antes.
 */
final class PatientReport
{
    public const AGE_BANDS = [
        ['0-17', 0, 17],
        ['18-34', 18, 34],
        ['35-54', 35, 54],
        ['55-74', 55, 74],
        ['75+', 75, null],
    ];

    public const UNKNOWN = 'Sin dato';

    /**
     * @return array{total: int, age_bands: list<array{band: string, count: int}>, sexes: list<array{label: string, count: int}>, areas: list<array{area: string, count: int}>}
     */
    public function demographics(int $topAreas = 15): array
    {
        $today = ClinicClock::today();
        $bands = [];
        foreach (self::AGE_BANDS as [$label]) {
            $bands[$label] = 0;
        }
        $bands[self::UNKNOWN] = 0;
        $sexes = [];
        $areas = [];
        $total = 0;

        Patient::query()
            ->where('status', '!=', PatientStatus::Archived->value)
            ->select(['id', 'birth_date', 'sex', 'district'])
            ->toBase()
            ->orderBy('id')
            ->chunk(1000, function ($rows) use (&$bands, &$sexes, &$areas, &$total, $today): void {
                foreach ($rows as $row) {
                    $total++;
                    $label = self::UNKNOWN;
                    if ($row->birth_date) {
                        $age = (int) CarbonImmutable::parse($row->birth_date)->diffInYears($today);
                        foreach (self::AGE_BANDS as [$band, $min, $max]) {
                            if ($age >= $min && ($max === null || $age <= $max)) {
                                $label = $band;
                                break;
                            }
                        }
                    }
                    $bands[$label]++;

                    $sex = Sex::tryFrom((string) $row->sex);
                    $sexLabel = ($sex === null || $sex === Sex::Unknown) ? self::UNKNOWN : $sex->label();
                    $sexes[$sexLabel] = ($sexes[$sexLabel] ?? 0) + 1;

                    $area = trim((string) $row->district);
                    $area = $area === '' ? self::UNKNOWN : mb_convert_case(mb_strtolower($area), MB_CASE_TITLE);
                    $areas[$area] = ($areas[$area] ?? 0) + 1;
                }
            });

        arsort($sexes);
        arsort($areas);

        return [
            'total' => $total,
            'age_bands' => array_map(fn ($band, $count) => ['band' => (string) $band, 'count' => $count], array_keys($bands), $bands),
            'sexes' => array_map(fn ($label, $count) => ['label' => (string) $label, 'count' => $count], array_keys($sexes), $sexes),
            'areas' => array_slice(array_map(fn ($area, $count) => ['area' => (string) $area, 'count' => $count], array_keys($areas), $areas), 0, $topAreas),
        ];
    }

    /**
     * @return array{new_patients: int, returning_patients: int, total_visits: int, visits_per_patient: float, registered: int}
     */
    public function visits(ReportRange $range): array
    {
        $inWindow = Appointment::query()
            ->whereIn('status', SchedulingReport::KEPT)
            ->where('starts_at', '>=', $range->start)
            ->where('starts_at', '<', $range->end)
            ->selectRaw('patient_id, COUNT(*) as n')
            ->groupBy('patient_id')
            ->toBase()->get();

        $seenBefore = Appointment::query()
            ->whereIn('status', SchedulingReport::KEPT)
            ->where('starts_at', '<', $range->start)
            ->whereIn('patient_id', $inWindow->pluck('patient_id')->all())
            ->distinct()->pluck('patient_id')->flip();

        $returning = $inWindow->filter(fn ($row) => $seenBefore->has($row->patient_id))->count();
        $visits = (int) $inWindow->sum('n');
        $active = $inWindow->count();

        return [
            'new_patients' => $active - $returning,
            'returning_patients' => $returning,
            'total_visits' => $visits,
            'visits_per_patient' => $active > 0 ? round($visits / $active, 2) : 0.0,
            // Altas de ficha en el rango (dato propio, útil para Perú: pacientes registrados en el período).
            'registered' => Patient::query()->where('created_at', '>=', $range->start)->where('created_at', '<', $range->end)->count(),
        ];
    }
}

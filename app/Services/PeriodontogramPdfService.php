<?php

namespace App\Services;

use App\Models\Clinic;
use App\Models\PeriodontogramSnapshot;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * PDF del periodontograma (A4 horizontal). Solo tablas: DomPDF no dibuja SVG de forma fiable,
 * por eso el gráfico de líneas queda solo en pantalla (pendiente anotado en CLAUDE-LOG).
 * La autorización la hace el controlador; aquí no se vuelve a pedir Gate.
 */
final class PeriodontogramPdfService
{
    public function __construct(private readonly PeriodontogramService $periodontogram) {}

    /** @return array<string, mixed> */
    public function viewData(PeriodontogramSnapshot $snapshot): array
    {
        $snapshot->loadMissing(['patient', 'recorder', 'closer']);
        $clinic = Clinic::query()->find($snapshot->clinic_id);
        $timezone = ($clinic !== null && $clinic->timezone !== '') ? $clinic->timezone : 'America/Lima';

        return [
            'clinic' => $clinic,
            'patient' => $snapshot->patient,
            'snapshot' => $snapshot,
            'grid' => $this->periodontogram->grid($snapshot),
            'indices' => $this->periodontogram->indices($snapshot),
            'arches' => [
                ['label' => 'Arcada superior', 'teeth' => PeriodontogramService::UPPER_TEETH, 'faces' => [['face' => 'buccal', 'label' => 'Vestibular'], ['face' => 'lingual', 'label' => 'Palatino']]],
                ['label' => 'Arcada inferior', 'teeth' => PeriodontogramService::LOWER_TEETH, 'faces' => [['face' => 'lingual', 'label' => 'Lingual'], ['face' => 'buccal', 'label' => 'Vestibular']]],
            ],
            'printedAt' => now()->timezone($timezone),
        ];
    }

    public function download(PeriodontogramSnapshot $snapshot): Response
    {
        $data = $this->viewData($snapshot);
        $hc = Str::slug((string) $data['patient']->clinical_record_number, '-');
        $filename = sprintf('periodontograma-%s-%s.pdf', $hc !== '' ? $hc : 'paciente', $snapshot->recorded_on->format('Y-m-d'));

        return Pdf::loadView('pdf.periodontogram', $data)
            ->setPaper('a4', 'landscape')
            ->download($filename);
    }
}

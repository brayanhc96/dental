<?php

namespace App\Services;

use App\Models\Clinic;
use App\Models\Odontogram;
use App\Models\OdontogramFinding;
use App\Models\User;
use App\Support\OdontogramCanvas;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

final class OdontogramMinsaPdfService
{
    /**
     * @return array<string, mixed>
     */
    public function viewData(Odontogram $odontogram): array
    {
        $odontogram->loadMissing([
            'patient',
            'findings' => fn ($query) => $query->whereNull('voided_at')->with('catalog')->orderBy('id'),
        ]);

        $patient = $odontogram->patient;
        $findings = $odontogram->findings;
        $paint = OdontogramCanvas::paint($findings);
        $rows = OdontogramCanvas::rows($odontogram->dentition, $paint['spans']);
        $clinic = Clinic::query()->find($odontogram->clinic_id);
        $timezone = ($clinic !== null && $clinic->timezone !== '') ? $clinic->timezone : 'America/Lima';
        $professional = User::query()->find($odontogram->opened_by);

        return [
            'clinic' => $clinic,
            'patient' => $patient,
            'odontogram' => $odontogram,
            'rows' => $rows,
            'paint' => $paint['teeth'],
            'specificationLines' => $this->specificationLines($findings),
            'professional' => $professional,
            'printedAt' => now()->timezone($timezone),
        ];
    }

    public function download(Odontogram $odontogram): Response
    {
        $data = $this->viewData($odontogram);
        $patient = $data['patient'];
        $hc = Str::slug((string) $patient->clinical_record_number, '-');
        $filename = sprintf('odontograma-minsa-%s-v%d.pdf', $hc !== '' ? $hc : 'paciente', $odontogram->version);

        return Pdf::loadView('pdf.odontogram-minsa', $data)
            ->setPaper('a4', 'portrait')
            ->download($filename);
    }

    /**
     * @param  iterable<OdontogramFinding>  $findings
     * @return list<array{label: string, detail: string}>
     */
    private function specificationLines(iterable $findings): array
    {
        $lines = [];

        foreach ($findings as $finding) {
            $name = $finding->catalog !== null ? $finding->catalog->name : (string) $finding->finding_code;
            $location = $this->locationLabel($finding);
            $sigla = $finding->abbreviation ? ' · '.$finding->abbreviation : '';
            $condition = $finding->condition->label();

            $lines[] = [
                'label' => trim($location.' — '.$name.$sigla),
                'detail' => $condition,
            ];
        }

        return $lines;
    }

    private function locationLabel(OdontogramFinding $finding): string
    {
        if ($finding->tooth !== null && $finding->tooth_to !== null) {
            return 'Piezas '.$finding->tooth.'–'.$finding->tooth_to;
        }

        if ($finding->tooth !== null) {
            $faces = $finding->surfaces ?? [];
            $suffix = $faces !== [] ? ' ('.implode('', $faces).')' : '';

            return 'Pieza '.$finding->tooth.$suffix;
        }

        if ($finding->arch) {
            return 'Arcada '.($finding->arch === 'upper' ? 'superior' : 'inferior');
        }

        return 'Boca';
    }
}

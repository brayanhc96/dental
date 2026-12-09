<?php

namespace App\Services;

use App\Enums\PrescriptionStatus;
use App\Models\Prescription;
use App\Support\ClinicClock;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

/**
 * PDF de una receta concreta. Reutiliza la vista `pdf.clinical-document` y la leyenda de
 * {@see ClinicalPdfService} para que se vea igual que los demás documentos clínicos.
 *
 * Como DentalPin: los datos del prescriptor salen de la copia congelada al emitir, y una receta en
 * borrador o anulada se puede imprimir pero lleva una marca visible.
 */
final class PrescriptionPdfService
{
    public const TITLE = 'Receta médica';

    public function download(Prescription $prescription): Response
    {
        return Pdf::loadView('pdf.clinical-document', $this->viewData($prescription))
            ->setPaper('a4')
            ->download($this->filename($prescription));
    }

    public function html(Prescription $prescription): string
    {
        return view('pdf.clinical-document', $this->viewData($prescription))->render();
    }

    /**
     * @return array{title: string, bodyHtml: string, legend: string}
     */
    private function viewData(Prescription $prescription): array
    {
        return [
            'title' => self::TITLE,
            'bodyHtml' => $this->body($prescription),
            'legend' => ClinicalPdfService::LEGEND,
        ];
    }

    private function body(Prescription $prescription): string
    {
        $prescription->loadMissing(['patient.clinic', 'items', 'prescriber']);
        $patient = $prescription->patient;
        $clinic = $patient->clinic;

        $clinicParts = array_values(array_filter([
            $clinic?->trade_name ?: 'Clínica',
            filled($clinic?->ruc) ? 'RUC '.$clinic->ruc : null,
            filled($clinic?->fiscal_address) ? $clinic->fiscal_address : null,
        ]));

        // Emitida o anulada tras emitir: snapshot. Borrador: datos actuales del autor, solo como vista previa.
        $name = $prescription->prescriber_name;
        $license = $prescription->license_number;

        if ($prescription->issued_at === null) {
            $user = $prescription->prescriber;
            $name = $user !== null ? trim(($user->title_prefix ? $user->title_prefix.' ' : '').$user->name) : null;
            $license = $user?->cop_number;
        }

        $date = $prescription->issued_at !== null
            ? ClinicClock::toLocal($prescription->issued_at)->format('d/m/Y')
            : ClinicClock::today()->format('d/m/Y');

        $html = '';

        $mark = match ($prescription->status) {
            PrescriptionStatus::Draft => 'BORRADOR — SIN VALIDEZ',
            PrescriptionStatus::Cancelled => 'RECETA ANULADA',
            default => null,
        };

        if ($mark !== null) {
            $html .= '<p style="border:2px solid #b91c1c;color:#b91c1c;font-size:16px;font-weight:bold;text-align:center;padding:6px;margin:0 0 12px;">'.e($mark).'</p>';
        }

        $html .= '<p>Clínica: '.e(implode(' — ', $clinicParts)).'<br>';
        $html .= 'Paciente: '.e($patient->full_name).'<br>';
        $html .= 'Documento: '.e(trim($patient->document_type->label().' '.$patient->document_number)).'<br>';
        $html .= 'Profesional: '.e($name ?? '—').' · COP '.e(filled($license) ? $license : '—').'<br>';
        $html .= 'Fecha (Lima): '.e($date).'</p>';

        $html .= '<p style="font-size:16px;font-weight:bold;margin:12px 0 6px;">Rp.</p>';
        $html .= '<table style="width:100%;border-collapse:collapse;font-size:11px;">';
        $html .= '<tr>';

        foreach (['Medicamento', 'Dosis', 'Vía', 'Frecuencia', 'Duración', 'Indicaciones'] as $head) {
            $html .= '<th style="border:1px solid #94a3b8;padding:4px;text-align:left;background:#f1f5f9;">'.e($head).'</th>';
        }

        $html .= '</tr>';

        foreach ($prescription->items as $item) {
            $cells = [
                $item->medication_name,
                trim(($item->dosage ?? '').' '.($item->unit ?? '')),
                (string) $item->route,
                (string) $item->frequency,
                (string) $item->duration,
                (string) $item->instructions,
            ];
            $html .= '<tr>';

            foreach ($cells as $cell) {
                $html .= '<td style="border:1px solid #94a3b8;padding:4px;vertical-align:top;">'.nl2br(e($cell), false).'</td>';
            }

            $html .= '</tr>';
        }

        $html .= '</table>';

        if (filled($prescription->notes)) {
            $html .= '<p style="margin-top:12px;">Notas: '.nl2br(e((string) $prescription->notes), false).'</p>';
        }

        $html .= '<p style="margin-top:48px;">Firma y sello del profesional: _______________________</p>';

        return $html;
    }

    private function filename(Prescription $prescription): string
    {
        $record = preg_replace('/[^A-Za-z0-9\-]+/', '-', (string) $prescription->patient->clinical_record_number);
        $record = trim((string) $record, '-') ?: 'paciente';

        return 'receta-'.$record.'-'.$prescription->id.'.pdf';
    }
}

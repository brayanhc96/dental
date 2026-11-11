<?php

namespace App\Http\Controllers;

use App\Models\Patient;
use App\Models\PeriodontogramSnapshot;
use App\Services\AuditLogger;
use App\Services\PeriodontogramPdfService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class PeriodontogramPdfController extends Controller
{
    public function __invoke(Patient $patient, PeriodontogramSnapshot $snapshot, PeriodontogramPdfService $pdf, AuditLogger $audit): Response
    {
        abort_unless((int) $snapshot->patient_id === (int) $patient->id, 404);

        // Igual que el PDF MINSA: imprimir es parte de la historia clínica (clinical.view) además de leer el periodontograma.
        Gate::authorize('viewClinical', $patient);
        Gate::authorize('view', $snapshot);

        // Ley 29733: la impresión de la historia clínica también queda en la auditoría de accesos.
        $audit->log('clinical_record.viewed', $snapshot, [], ['format' => 'pdf_periodontogram']);

        return $pdf->download($snapshot);
    }
}

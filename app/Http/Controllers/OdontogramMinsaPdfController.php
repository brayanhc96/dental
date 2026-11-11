<?php

namespace App\Http\Controllers;

use App\Models\Odontogram;
use App\Models\Patient;
use App\Services\AuditLogger;
use App\Services\OdontogramMinsaPdfService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class OdontogramMinsaPdfController extends Controller
{
    public function __invoke(Patient $patient, Odontogram $odontogram, OdontogramMinsaPdfService $pdf, AuditLogger $audit): Response
    {
        abort_unless((int) $odontogram->patient_id === (int) $patient->id, 404);

        Gate::authorize('viewClinical', $patient);
        Gate::authorize('view', $odontogram);

        // Ley 29733: la impresión de la historia clínica también queda en la auditoría de accesos.
        $audit->log('clinical_record.viewed', $odontogram, [], ['format' => 'pdf_minsa']);

        return $pdf->download($odontogram);
    }
}

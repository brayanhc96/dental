<?php

namespace App\Http\Controllers;

use App\Models\Odontogram;
use App\Models\Patient;
use App\Services\OdontogramMinsaPdfService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class OdontogramMinsaPdfController extends Controller
{
    public function __invoke(Patient $patient, Odontogram $odontogram, OdontogramMinsaPdfService $pdf): Response
    {
        abort_unless((int) $odontogram->patient_id === (int) $patient->id, 404);

        // El PDF es un documento clínico: exige clinical.view (el asistente solo ve el odontograma en pantalla).
        Gate::authorize('viewClinical', $patient);
        Gate::authorize('view', $odontogram);

        return $pdf->download($odontogram);
    }
}

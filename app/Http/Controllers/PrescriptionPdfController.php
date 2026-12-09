<?php

namespace App\Http\Controllers;

use App\Models\Prescription;
use App\Services\PrescriptionPdfService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Descarga el PDF de una receta. La ruta exige `prescriptions.view`; además el usuario debe poder ver
 * al paciente (misma policy que la ficha). El scope de clínica hace que una receta ajena dé 404.
 */
class PrescriptionPdfController extends Controller
{
    public function __invoke(Prescription $prescription, PrescriptionPdfService $pdf): Response
    {
        // Paciente archivado/eliminado (soft delete) o ajeno: no hay documento que mostrar.
        abort_if($prescription->patient === null, 404);
        Gate::authorize('view', $prescription->patient);

        return $pdf->download($prescription);
    }
}

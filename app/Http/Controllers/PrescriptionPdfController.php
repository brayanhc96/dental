<?php

namespace App\Http\Controllers;

use App\Models\Prescription;
use App\Services\ClinicalPdfService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class PrescriptionPdfController extends Controller
{
    public function __invoke(Prescription $prescription, ClinicalPdfService $pdf): Response
    {
        Gate::authorize('downloadPdf', $prescription);

        return $pdf->downloadPrescription($prescription);
    }
}

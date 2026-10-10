<?php

namespace App\Http\Controllers;

use App\Enums\DocumentKind;
use App\Models\Patient;
use App\Models\User;
use App\Services\ClinicalPdfService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class ClinicalPdfController extends Controller
{
    public function prescription(Patient $patient, ClinicalPdfService $pdf): Response
    {
        return $this->download($patient, $pdf, DocumentKind::Prescription, 'issue-prescription');
    }

    public function consent(Patient $patient, ClinicalPdfService $pdf): Response
    {
        return $this->download($patient, $pdf, DocumentKind::Consent, 'issue-consent');
    }

    private function download(Patient $patient, ClinicalPdfService $pdf, DocumentKind $kind, string $ability): Response
    {
        Gate::authorize($ability, $patient);

        $user = request()->user();
        abort_unless($user instanceof User, 403);

        return $pdf->download($patient, $user, $kind);
    }
}

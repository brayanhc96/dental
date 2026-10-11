<?php

namespace App\Http\Controllers;

use App\Models\Patient;
use App\Models\PatientFile;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Descarga de archivos clínicos (disco privado). Requiere historia clínica y pertenecer al paciente. */
class PatientFileController extends Controller
{
    public function download(Patient $patient, PatientFile $file): StreamedResponse|Response
    {
        Gate::authorize('viewClinical', $patient);
        abort_unless((int) $file->patient_id === (int) $patient->id, 404);

        return Storage::disk($file->disk)->download($file->path, $file->original_name);
    }
}

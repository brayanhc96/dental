<?php

namespace App\Http\Controllers;

use App\Models\Patient;
use App\Models\PatientFile;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Descarga y vista previa de archivos clínicos (disco privado). Requiere historia clínica y pertenecer al paciente. */
class PatientFileController extends Controller
{
    public function download(Patient $patient, PatientFile $file): StreamedResponse|Response
    {
        $this->authorizeFile($patient, $file);

        return Storage::disk($file->disk)->download($file->path, $file->original_name);
    }

    public function preview(Patient $patient, PatientFile $file, Request $request): StreamedResponse|Response
    {
        $this->authorizeFile($patient, $file);

        $useThumb = $request->boolean('thumb', true);
        $disk = Storage::disk($file->disk);
        $path = $useThumb && filled($file->thumbnail_path) ? $file->thumbnail_path : $file->path;

        if (! $disk->exists($path)) {
            abort_unless($disk->exists($file->path), 404);
            $path = $file->path;
        }

        $mime = $useThumb && filled($file->thumbnail_path) && $path === $file->thumbnail_path
            ? 'image/jpeg'
            : $file->mime;

        abort_unless(str_starts_with($mime, 'image/') || $mime === 'application/pdf', 404);

        return $disk->response($path, headers: [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    private function authorizeFile(Patient $patient, PatientFile $file): void
    {
        Gate::authorize('viewClinical', $patient);
        abort_unless((int) $file->patient_id === (int) $patient->id, 404);
    }
}

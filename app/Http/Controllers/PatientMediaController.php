<?php

namespace App\Http\Controllers;

use App\Models\Patient;
use App\Models\PatientFile;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Muestra en el navegador (no descarga) un archivo clínico o su miniatura, para la galería y el
 * visor del módulo media. `?variant=thumb|medium|full`; si la miniatura no existe usa el original.
 * Mismas reglas que la descarga: historia clínica del paciente y archivo de ese paciente.
 */
class PatientMediaController extends Controller
{
    public function show(Request $request, Patient $patient, PatientFile $file): StreamedResponse
    {
        Gate::authorize('viewClinical', $patient);
        abort_unless((int) $file->patient_id === (int) $patient->id, 404);

        $variant = (string) $request->query('variant', 'full');
        $path = match ($variant) {
            'thumb' => $file->thumb_path ?: $file->medium_path ?: $file->path,
            'medium' => $file->medium_path ?: $file->path,
            default => $file->path,
        };
        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk($file->disk);
        if ($path !== $file->path && ! $disk->exists($path)) {
            $path = $file->path; // miniatura perdida: se usa el original
        }
        abort_unless($disk->exists($path), 404);
        $mime = $path === $file->path ? (string) $file->mime : 'image/jpeg';

        return $disk->response($path, $file->original_name, [
            'Content-Type' => $mime,
            // Dato de salud (Ley 29733): que no quede en la caché del navegador de una PC compartida.
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], 'inline');
    }
}

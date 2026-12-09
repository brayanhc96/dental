<?php

namespace App\Http\Controllers;

use App\Models\Patient;
use App\Services\DataProtectionService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Descarga JSON con los datos personales del titular (identidad, consentimientos y solicitudes ARCO).
 * El scope por clínica del modelo Patient hace que un paciente de otra clínica dé 404.
 */
class DataProtectionExportController extends Controller
{
    public function show(Patient $patient, DataProtectionService $service): Response
    {
        Gate::authorize('view', $patient);

        $json = json_encode($service->export($patient), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $name = 'datos-personales-'.($patient->clinical_record_number ?: $patient->id).'.json';

        return response($json, 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Services\Agenda\AppointmentIcsExporter;
use App\Services\Agenda\CheckinTokens;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Agenda (réplica DentalPin `agenda`): exportación ICS de una cita (lectura de la cita) y
 * QR de llegada en SVG (gestión de la cita). Autorización con AppointmentPolicy existente.
 */
class AgendaExportController extends Controller
{
    public function ics(Appointment $appointment, AppointmentIcsExporter $exporter): Response
    {
        Gate::authorize('view', $appointment);

        return response($exporter->export($appointment), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$exporter->filename($appointment).'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function checkinQr(Appointment $appointment, CheckinTokens $tokens): Response
    {
        Gate::authorize('transition', $appointment);

        $minted = $tokens->mint($appointment);

        return response($tokens->qrSvg($minted['url']), 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}

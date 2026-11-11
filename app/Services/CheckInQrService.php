<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Support\ClinicClock;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\URL;

/**
 * Check-in por QR: la URL firmada y temporal identifica la cita; quien la escanea en recepción
 * debe estar autenticado con appointments.manage. Marcar llegada pasa la cita a «En espera».
 */
class CheckInQrService
{
    public function __construct(
        private AppointmentBookingService $booking,
    ) {}

    /** URL firmada válida hasta el final del día de la cita (hora Lima). */
    public function url(Appointment $appointment): string
    {
        $expires = ClinicClock::toLocal($appointment->starts_at)->endOfDay();

        return URL::temporarySignedRoute('appointments.checkin', $expires, ['appointment' => $appointment->id]);
    }

    /**
     * @return array{appointment: Appointment, already: bool}
     */
    public function checkIn(Appointment $appointment): array
    {
        if (in_array($appointment->status, [AppointmentStatus::Waiting, AppointmentStatus::InChair, AppointmentStatus::Completed], true)) {
            return ['appointment' => $appointment, 'already' => true];
        }

        return [
            'appointment' => $this->booking->transition($appointment, AppointmentStatus::Waiting),
            'already' => false,
        ];
    }

    /**
     * QR como SVG inline. Sin librería QR instalada en vendor (ver composer.lock): devuelve null
     * y la vista muestra el enlace copiable. Pendiente: añadir una librería QR cuando se pueda tocar composer.json.
     */
    public function svg(string $url): ?string
    {
        if (class_exists(Writer::class)) {
            $renderer = new ImageRenderer(
                new RendererStyle(220, 1),
                new SvgImageBackEnd,
            );

            return (new Writer($renderer))->writeString($url);
        }

        return null;
    }
}

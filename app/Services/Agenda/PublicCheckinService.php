<?php

namespace App\Services\Agenda;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Services\AppointmentBookingService;
use App\Services\AuditLogger;
use App\Support\ClinicContext;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Canje público del QR de llegada (sin login). Igual que DentalPin `AppointmentService.public_checkin`:
 * Programada/Confirmada → llegada (aquí `En espera`, que fija `checked_in_at`) por la máquina de estados
 * canónica; volver a escanear una cita ya en espera es idempotente; otro estado se rechaza.
 * Límites: por IP y por código (DentalPin: 20/min y 5 cada 15 min).
 */
final class PublicCheckinService
{
    public const DONE = 'done';

    public const ALREADY = 'already';

    public const INVALID = 'invalid';

    public const WRONG_STATE = 'wrong_state';

    public const THROTTLED = 'throttled';

    public function __construct(
        private readonly CheckinTokens $tokens,
        private readonly AppointmentBookingService $bookings,
        private readonly AuditLogger $audit,
    ) {}

    public function redeem(string $token, string $ip): string
    {
        $ipKey = 'agenda-checkin-ip:'.$ip;
        $tokenKey = 'agenda-checkin-token:'.hash('sha256', $token);

        if (RateLimiter::tooManyAttempts($ipKey, (int) config('agenda.checkin_ip_per_minute', 20))
            || RateLimiter::tooManyAttempts($tokenKey, (int) config('agenda.checkin_token_per_window', 5))) {
            return self::THROTTLED;
        }
        RateLimiter::hit($ipKey, 60);
        RateLimiter::hit($tokenKey, 15 * 60);

        $ids = $this->tokens->verify($token);
        if ($ids === null) {
            return self::INVALID;
        }
        [$appointmentId, $clinicId] = $ids;

        return ClinicContext::run($clinicId, function () use ($appointmentId, $clinicId): string {
            $appointment = Appointment::query()
                ->where('clinic_id', $clinicId)
                ->whereKey($appointmentId)
                ->first();

            if ($appointment === null) {
                return self::INVALID;
            }

            if ($appointment->status === AppointmentStatus::Waiting) {
                return self::ALREADY;
            }

            if (! in_array($appointment->status, [AppointmentStatus::Scheduled, AppointmentStatus::Confirmed], true)) {
                return self::WRONG_STATE;
            }

            try {
                $appointment = $this->bookings->transition($appointment, AppointmentStatus::Waiting);
            } catch (ValidationException) {
                // Doble escaneo simultáneo: si otra petición ya la registró, es éxito.
                return $appointment->fresh()?->status === AppointmentStatus::Waiting ? self::ALREADY : self::WRONG_STATE;
            }

            $this->audit->log('appointments.checked_in_qr', $appointment, [], ['note' => 'qr-checkin']);

            return self::DONE;
        });
    }
}

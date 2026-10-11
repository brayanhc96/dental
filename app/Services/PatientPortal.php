<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Enums\IdentityDocumentType;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\Clinic;
use App\Models\Patient;
use App\Models\PatientLoginChallenge;
use App\Support\ClinicClock;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;

/**
 * Reglas del portal de pacientes (M12B, MVP). Todo lo que el paciente hace pasa por aquí.
 * No expone odontograma, notas, diagnósticos ni anamnesis.
 */
final class PatientPortal
{
    public const CODE_TTL_MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    public const LOCKS_PER_HOUR = 3;

    public const LOCK_MINUTES = 30;

    public const IDLE_MINUTES = 30;

    public const GENERIC_FAILURE = 'No pudimos verificar sus datos. Revise la información o acuda al consultorio.';

    public function clinic(): ?Clinic
    {
        return Clinic::query()->find(config('public_api.clinic_id', 1));
    }

    public function portalOpen(): bool
    {
        return (bool) $this->clinic()?->portal_enabled;
    }

    /** Canal de verificación disponible para el paciente, o null si no hay forma de enviar el código. */
    public function channelFor(Patient $patient): ?string
    {
        $clinic = $this->clinic();
        $channels = $clinic?->portal_channels;
        $channels = is_string($channels) ? (json_decode($channels, true) ?: []) : (array) $channels;

        if (! in_array('whatsapp', $channels, true)) {
            return null;
        }

        return $this->destinationFor($patient) !== null ? 'whatsapp' : null;
    }

    /** Número de contacto: para menores (< 18 años) el del apoderado. */
    public function destinationFor(Patient $patient): ?string
    {
        $isMinor = $patient->birth_date !== null && $patient->birth_date->diffInYears(ClinicClock::today()) < 18;
        $number = $isMinor ? $patient->guardian_phone_e164 : $patient->phone_e164;
        $digits = preg_replace('/\D/', '', (string) $number) ?? '';

        return strlen($digits) >= 9 ? $digits : null;
    }

    public function masked(string $digits): string
    {
        return '••• ••• '.substr($digits, -3);
    }

    /** Identifica al paciente. Cualquier fallo devuelve null (sin revelar cuál dato falló). */
    public function identify(string $documentType, string $documentNumber, string $birthDate): ?Patient
    {
        $type = IdentityDocumentType::tryFrom($documentType);
        if ($type === null || $type === IdentityDocumentType::None) {
            return null;
        }

        $patient = Patient::query()
            ->where('document_type', $type->value)
            ->where('document_number', trim($documentNumber))
            ->first();

        if ($patient === null || ! $patient->portal_enabled || $this->isLocked($patient)) {
            return null;
        }

        if ($patient->birth_date === null || $patient->birth_date->format('Y-m-d') !== $birthDate) {
            return null;
        }

        return $this->channelFor($patient) === null ? null : $patient;
    }

    public function isLocked(Patient $patient): bool
    {
        $until = $patient->portal_locked_until;

        return $until instanceof Carbon && $until->isFuture();
    }

    /** Crea un desafío con código de 6 dígitos. Devuelve null si el paciente quedó bloqueado. */
    public function issue(Patient $patient): ?PatientLoginChallenge
    {
        $recentLocks = PatientLoginChallenge::query()
            ->where('patient_id', $patient->id)
            ->where('status', PatientLoginChallenge::STATUS_LOCKED)
            ->where('created_at', '>=', now()->subHour())
            ->count();

        if ($recentLocks >= self::LOCKS_PER_HOUR) {
            $this->lock($patient);

            return null;
        }

        $digits = $this->destinationFor($patient);
        $code = (string) random_int(100000, 999999);

        $challenge = PatientLoginChallenge::query()->create([
            'patient_id' => $patient->id,
            'channel' => 'whatsapp',
            'destination_masked' => $this->masked((string) $digits),
            'code_hash' => hash('sha256', $code),
            // Entrega asistida: recepción lo envía por WhatsApp; se guarda cifrado solo hasta vencer o verificar.
            'code_cipher' => Crypt::encryptString($code),
            'status' => PatientLoginChallenge::STATUS_PENDING,
            'delivery_status' => 'assisted_pending',
            'expires_at' => now()->addMinutes(self::CODE_TTL_MINUTES),
        ]);

        return $challenge;
    }

    /** Verifica el código. Tras el máximo de intentos el desafío queda bloqueado. */
    public function verify(PatientLoginChallenge $challenge, string $code): bool
    {
        if ($challenge->status !== PatientLoginChallenge::STATUS_PENDING || $challenge->expires_at->isPast()) {
            return false;
        }

        $challenge->increment('attempts');
        $challenge->refresh();

        if (hash_equals($challenge->code_hash, hash('sha256', trim($code)))) {
            $challenge->forceFill([
                'status' => PatientLoginChallenge::STATUS_VERIFIED,
                'verified_at' => now(),
                'code_cipher' => null,
            ])->save();

            return true;
        }

        if ($challenge->attempts >= self::MAX_ATTEMPTS) {
            $challenge->forceFill(['status' => PatientLoginChallenge::STATUS_LOCKED, 'code_cipher' => null])->save();
            $patient = $challenge->patient;
            if ($patient !== null && PatientLoginChallenge::query()->where('patient_id', $patient->id)->where('status', PatientLoginChallenge::STATUS_LOCKED)->where('created_at', '>=', now()->subHour())->count() >= self::LOCKS_PER_HOUR) {
                $this->lock($patient);
            }
        }

        return false;
    }

    private function lock(Patient $patient): void
    {
        $patient->forceFill(['portal_locked_until' => now()->addMinutes(self::LOCK_MINUTES)])->save();
    }

    /** Inicia sesión del paciente en el guard `patient` (regenera la sesión). */
    public function signIn(Patient $patient): void
    {
        session()->regenerate();
        Auth::guard('patient')->login($patient);
        session(['portal_last_activity' => now()->timestamp]);

        $patient->forceFill(['portal_last_login_at' => now()])->save();
        $this->audit('portal.login', $patient, [], [], $patient);
    }

    public function signOut(): void
    {
        Auth::guard('patient')->logout();
        session()->invalidate();
        session()->regenerateToken();
    }

    public function idleExpired(): bool
    {
        $last = (int) session('portal_last_activity', 0);

        return $last === 0 || now()->timestamp - $last > self::IDLE_MINUTES * 60;
    }

    /**
     * Próximas (desde ahora) y pasadas, solo del paciente identificado.
     *
     * @return array{upcoming: Collection<int, Appointment>, past: Collection<int, Appointment>}
     */
    public function appointmentsFor(Patient $patient): array
    {
        $base = Appointment::query()->where('patient_id', $patient->id);

        return [
            'upcoming' => (clone $base)->where('starts_at', '>=', now())->whereIn('status', ['requested', 'scheduled', 'confirmed', 'waiting', 'in_chair'])->orderBy('starts_at')->limit(20)->get(),
            'past' => (clone $base)->where(fn (Builder $q) => $q->where('starts_at', '<', now())->orWhereIn('status', ['cancelled', 'completed', 'no_show']))->orderByDesc('starts_at')->limit(10)->get(),
        ];
    }

    /** Cancela una cita propia si cumple la anticipación mínima. Devuelve mensaje de error o null si todo bien. */
    public function cancelAppointment(Patient $patient, int $appointmentId): ?string
    {
        $appointment = Appointment::query()->where('patient_id', $patient->id)->whereKey($appointmentId)->first();

        if ($appointment === null) {
            abort(404);
        }

        if (! in_array($appointment->status, [AppointmentStatus::Requested, AppointmentStatus::Scheduled, AppointmentStatus::Confirmed], true)) {
            return 'Esta cita ya no se puede cancelar desde el portal.';
        }

        $minHours = (int) config('public_api.online_cancel_min_hours', 12);
        if ($appointment->starts_at->lt(now()->addHours($minHours))) {
            return "Faltan menos de {$minHours} horas para su cita. Para cancelarla, escríbanos por WhatsApp.";
        }

        $from = $appointment->status->value;
        app(AppointmentBookingService::class)->transition($appointment, AppointmentStatus::Cancelled, 'Cancelada desde el portal');
        $this->audit('portal.appointment_cancelled', $appointment, ['status' => $from], ['status' => AppointmentStatus::Cancelled->value], $patient);

        return null;
    }

    /** Datos de contacto editables por el paciente (teléfono y correo). */
    public function updateContact(Patient $patient, ?string $phone, ?string $email): void
    {
        $old = ['phone_e164' => $patient->phone_e164, 'email' => $patient->email];
        $new = ['phone_e164' => $phone, 'email' => $email];

        $patient->forceFill($new)->save();
        $this->audit('patient.portal_updated', $patient, $old, $new, $patient);
    }

    /**
     * Auditoría con actor paciente (AuditLogger solo distingue usuario y sistema).
     *
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    public function audit(string $action, Model $auditable, array $old, array $new, Patient $patient): AuditLog
    {
        return AuditLog::query()->create([
            'clinic_id' => $patient->clinic_id,
            'actor_type' => 'patient',
            'user_id' => null,
            'action' => $action,
            'auditable_type' => $auditable->getMorphClass(),
            'auditable_id' => $auditable->getKey(),
            'old_values' => $old === [] ? null : $old,
            'new_values' => $new === [] ? null : $new,
            'ip' => request()->ip(),
            'user_agent' => substr((string) request()->userAgent(), 0, 255) ?: null,
        ]);
    }

    /** Patient autenticado en el guard del portal (null si no hay sesión). */
    public function current(): ?Patient
    {
        $patient = Auth::guard('patient')->user();

        return $patient instanceof Patient ? $patient : null;
    }
}

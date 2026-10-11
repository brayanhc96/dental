<?php

namespace App\Services;

use App\Actions\Patients\CreatePatient;
use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\IdentityDocumentType;
use App\Enums\PatientStatus;
use App\Exceptions\PublicBookingException;
use App\Models\Appointment;
use App\Models\OnlineBookingRequest;
use App\Models\Patient;
use App\Models\Room;
use App\Models\Service;
use App\Models\User;
use App\Support\ClinicClock;
use App\Support\PublicId;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Reserva en línea (M12): la lógica que usan la API pública y, en el futuro, el portal (M12B).
 * Crea la cita en estado requested con source online, usando AppointmentBookingService (mismos locks y validaciones).
 */
final class OnlineBookingService
{
    /** Alfabeto sin caracteres ambiguos (sin 0/O/1/I). */
    private const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function __construct(
        private readonly AppointmentBookingService $bookings,
        private readonly PublicAvailabilityService $availability,
        private readonly CreatePatient $patients,
    ) {}

    /**
     * @param  array<string, mixed>  $data  cuerpo validado de POST /bookings
     * @return array{request: OnlineBookingRequest, appointment: Appointment, token: string}
     */
    public function book(array $data, ?string $ip, ?string $userAgent): array
    {
        $service = $this->service((string) $data['service_id']);
        $dentist = $this->dentist((string) $data['dentist_id'], $service);
        $start = CarbonImmutable::parse((string) $data['start'])->setTimezone(ClinicClock::timezone());
        $this->assertStartRules($start);

        $duration = max(5, (int) $service->default_duration_min);
        $end = $start->addMinutes($duration);

        return DB::transaction(function () use ($data, $service, $dentist, $start, $end, $ip, $userAgent): array {
            $patient = $this->patientFor($data['patient']);

            $active = Appointment::query()
                ->where('patient_id', $patient->id)
                ->where('status', AppointmentStatus::Requested->value)
                ->where('starts_at', '>=', now())
                ->count();

            if ($active >= (int) config('public_api.max_active_bookings_per_patient', 2)) {
                throw new PublicBookingException(409, 'too_many_active_bookings', 'Ya tienes reservas pendientes. Escríbenos por WhatsApp si necesitas otra.');
            }

            if (! $this->isFree($dentist, $service, $start)) {
                throw $this->slotUnavailable($service, $dentist, $start);
            }

            $room = $this->freeRoom($start->utc(), $end->utc());

            try {
                $appointment = $this->bookings->create([
                    'patient_id' => $patient->id,
                    'dentist_id' => $dentist->id,
                    'room_id' => $room?->id,
                    'service_id' => $service->id,
                    'starts_at' => $start->utc(),
                    'ends_at' => $end->utc(),
                    'reason' => $this->reason($data),
                    'source' => AppointmentSource::Online,
                    'status' => AppointmentStatus::Requested,
                ]);
            } catch (ValidationException $exception) {
                if (array_intersect(array_keys($exception->errors()), ['start_time', 'room_id', 'starts_at'])) {
                    throw $this->slotUnavailable($service, $dentist, $start);
                }

                throw $exception;
            }

            $token = Str::random(40);
            $request = OnlineBookingRequest::query()->create([
                'clinic_id' => $appointment->clinic_id,
                'appointment_id' => $appointment->id,
                'patient_id' => $patient->id,
                'code' => $this->code(),
                'manage_token_hash' => hash('sha256', $token),
                'channel' => 'web',
                'status' => 'received',
                'ip' => $ip,
                'user_agent' => $userAgent !== null ? mb_substr($userAgent, 0, 255) : null,
            ]);

            return ['request' => $request, 'appointment' => $appointment, 'token' => $token];
        }, 3);
    }

    /** Cancela desde el enlace público si faltan más de online_cancel_min_hours. */
    public function cancel(OnlineBookingRequest $request, ?string $reason): void
    {
        $appointment = Appointment::query()->whereKey($request->appointment_id)->firstOrFail();
        $hours = (int) config('public_api.online_cancel_min_hours', 12);

        if ($appointment->starts_at->lessThan(now()->addHours($hours))) {
            throw new PublicBookingException(409, 'cancel_window_closed', 'Ya no es posible cancelar en línea. Escríbenos por WhatsApp.');
        }

        $this->bookings->transition($appointment, AppointmentStatus::Cancelled, $reason ?: 'Cancelada por el paciente en línea');
        $request->forceFill(['status' => 'cancelled'])->save();
    }

    /** @return list<array{start: string, end: string, dentist_id: string}> */
    public function alternatives(Service $service, User $dentist, CarbonImmutable $around): array
    {
        $days = $this->availability->days(
            $service,
            $dentist,
            $around->startOfDay(),
            $around->startOfDay()->addDays(6),
        );

        $all = collect($days)->flatMap(fn (array $day) => $day['slots']);

        return $all->sortBy(fn (array $slot) => abs(CarbonImmutable::parse($slot['start'])->diffInMinutes($around)))
            ->take(3)
            ->values()
            ->all();
    }

    private function service(string $publicId): Service
    {
        $id = PublicId::decode('svc', $publicId);
        $service = $id === null ? null : Service::query()->whereKey($id)->where('is_active', true)->where('is_bookable_online', true)->first();

        if ($service === null) {
            throw ValidationException::withMessages(['service_id' => ['Elige un servicio reservable.']]);
        }

        return $service;
    }

    private function dentist(string $publicId, Service $service): User
    {
        $id = PublicId::decode('den', $publicId);
        $dentist = $id === null ? null : User::query()->role('dentist')->whereKey($id)->where('is_active', true)->where('is_bookable_online', true)->first();

        if ($dentist === null) {
            throw ValidationException::withMessages(['dentist_id' => ['Elige un profesional reservable.']]);
        }

        return $dentist;
    }

    private function assertStartRules(CarbonImmutable $start): void
    {
        $min = CarbonImmutable::now()->addMinutes((int) config('public_api.online_min_lead_minutes', 120));
        $max = CarbonImmutable::now()->addDays((int) config('public_api.online_max_days_ahead', 60));
        $slot = (int) config('public_api.slot_minutes', 15);

        if ($start->lt($min) || $start->gt($max)) {
            throw ValidationException::withMessages(['start' => ['Elige un horario dentro del plazo de reserva en línea.']]);
        }

        if ($start->minute % $slot !== 0 || $start->second !== 0) {
            throw ValidationException::withMessages(['start' => ['El horario debe caer en un bloque de '.$slot.' minutos.']]);
        }
    }

    private function isFree(User $dentist, Service $service, CarbonImmutable $start): bool
    {
        $day = CarbonImmutable::parse($start->format('Y-m-d'), ClinicClock::timezone());
        $slots = $this->availability->dentistSlots(
            $dentist,
            $day,
            max(5, (int) $service->default_duration_min),
            (int) config('public_api.slot_minutes', 15),
            CarbonImmutable::now(),
        );

        return collect($slots)->contains(fn (CarbonImmutable $candidate) => $candidate->equalTo($start));
    }

    private function slotUnavailable(Service $service, User $dentist, CarbonImmutable $start): PublicBookingException
    {
        return new PublicBookingException(409, 'slot_unavailable', 'Ese horario acaba de ocuparse. Elige otro.', [
            'alternatives' => $this->alternatives($service, $dentist, $start),
        ]);
    }

    private function freeRoom(CarbonImmutable $start, CarbonImmutable $end): ?Room
    {
        $rooms = Room::query()->where('is_active', true)->orderBy('sort_order')->get();

        if ($rooms->isEmpty()) {
            return null;
        }

        foreach ($rooms as $room) {
            $busy = Appointment::query()
                ->where('room_id', $room->id)
                ->whereIn('status', array_map(fn (AppointmentStatus $s) => $s->value, AppointmentStatus::blocking()))
                ->where('starts_at', '<', $end)
                ->where('ends_at', '>', $start)
                ->exists();

            if (! $busy) {
                return $room;
            }
        }

        throw new PublicBookingException(409, 'slot_unavailable', 'Ese horario acaba de ocuparse. Elige otro.');
    }

    /** @param  array<string, mixed>  $patient */
    private function patientFor(array $patient): Patient
    {
        $type = IdentityDocumentType::from((string) $patient['document_type']);
        $number = strtoupper(preg_replace('/\s+/', '', (string) $patient['document_number']) ?? '');

        $existing = Patient::query()
            ->where('document_type', $type->value)
            ->where('document_number', $number)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $lastNames = preg_split('/\s+/', trim((string) $patient['last_names'])) ?: [''];

        return $this->patients->execute([
            'clinic_id' => (int) config('public_api.clinic_id', 1),
            'document_type' => $type,
            'document_number' => $number,
            'first_names' => trim((string) $patient['first_names']),
            'paternal_surname' => $lastNames[0] ?: '-',
            'maternal_surname' => $lastNames[1] ?? null,
            'birth_date' => $patient['birth_date'] ?? null,
            'phone_e164' => isset($patient['phone']) ? '+51'.$patient['phone'] : ($patient['phone_e164'] ?? null),
            'email' => $patient['email'] ?? null,
            'status' => PatientStatus::Prospect,
            'data_consent_at' => now(),
        ]);
    }

    /** @param  array<string, mixed>  $data */
    private function reason(array $data): ?string
    {
        $comment = trim((string) ($data['comment'] ?? ''));

        return $comment === '' ? null : mb_substr('Solicitud web: '.$comment, 0, 255);
    }

    private function code(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }
        } while (OnlineBookingRequest::query()->where('code', $code)->exists());

        return $code;
    }
}

<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Enums\ScheduleExceptionType;
use App\Models\Appointment;
use App\Models\ClinicHour;
use App\Models\ProfessionalSchedule;
use App\Models\Room;
use App\Models\ScheduleException;
use App\Models\Service;
use App\Models\User;
use App\Support\ClinicClock;
use App\Support\PublicId;
use Carbon\CarbonImmutable;

/**
 * Disponibilidad para la reserva pública (M12, AvailabilityService::slots).
 * Horario del profesional ∩ horario del consultorio − excepciones − citas bloqueantes (incluye solicitudes),
 * con inicios cada slot_minutes donde cabe la duración del servicio y lead time mínimo. Zona Lima.
 */
final class PublicAvailabilityService
{
    /**
     * @return list<array{date: string, slots: list<array{start: string, end: string, dentist_id: string}>}>
     */
    public function days(Service $service, ?User $onlyDentist, CarbonImmutable $fromDate, CarbonImmutable $toDate, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $slotMinutes = (int) config('public_api.slot_minutes', 15);
        $lead = (int) config('public_api.online_min_lead_minutes', 120);
        $duration = max(5, (int) $service->default_duration_min);
        $days = [];

        $dentists = $onlyDentist !== null
            ? collect([$onlyDentist])
            : User::query()->role('dentist')->where('is_active', true)->where('is_bookable_online', true)->orderBy('name')->get();

        for ($day = $fromDate; $day->lte($toDate); $day = $day->addDay()) {
            $slots = [];

            foreach ($dentists as $dentist) {
                foreach ($this->dentistSlots($dentist, $day, $duration, $slotMinutes, $now->addMinutes($lead)) as $start) {
                    $slots[] = [
                        'start' => $start->toIso8601String(),
                        'end' => $start->addMinutes($duration)->toIso8601String(),
                        'dentist_id' => PublicId::encode('den', (int) $dentist->id),
                        '_sort' => $start->timestamp,
                    ];
                }
            }

            usort($slots, fn (array $a, array $b) => [$a['_sort'], $a['dentist_id']] <=> [$b['_sort'], $b['dentist_id']]);
            $days[] = [
                'date' => $day->format('Y-m-d'),
                'slots' => array_map(fn (array $s) => array_diff_key($s, ['_sort' => true]), $slots),
            ];
        }

        return $days;
    }

    /**
     * Inicios libres de un profesional en un día Lima.
     *
     * @return list<CarbonImmutable>
     */
    public function dentistSlots(User $dentist, CarbonImmutable $day, int $duration, int $slotMinutes, CarbonImmutable $earliest): array
    {
        $weekday = $day->dayOfWeekIso;
        $dayStart = ClinicClock::fromLocal($day->format('Y-m-d'), '00:00');
        $dayEnd = $dayStart->addDay();

        // Feriado de la clínica o bloqueo de día completo del profesional: no hay horario.
        $exceptions = ScheduleException::query()
            ->where('clinic_id', $dentist->clinic_id)
            ->where('starts_at', '<', $dayEnd)
            ->where('ends_at', '>', $dayStart)
            ->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $dentist->id))
            ->get();

        if ($exceptions->contains(fn (ScheduleException $e) => $e->type === ScheduleExceptionType::Holiday)) {
            return [];
        }

        // Intervalos del profesional ∩ consultorio (en minutos desde 00:00 Lima).
        $professional = ProfessionalSchedule::query()
            ->where('clinic_id', $dentist->clinic_id)
            ->where('user_id', $dentist->id)
            ->where('weekday', $weekday)
            ->get()
            ->map(fn (ProfessionalSchedule $t) => [$this->minutes($t->start_time), $this->minutes($t->end_time)]);

        $clinic = ClinicHour::query()
            ->where('clinic_id', $dentist->clinic_id)
            ->where('weekday', $weekday)
            ->get()
            ->map(fn (ClinicHour $t) => [$this->minutes($t->start_time), $this->minutes($t->end_time)]);

        $intervals = [];
        foreach ($professional as [$ps, $pe]) {
            foreach ($clinic as [$cs, $ce]) {
                $s = max($ps, $cs);
                $e = min($pe, $ce);
                if ($e > $s) {
                    $intervals[] = [$s, $e];
                }
            }
        }

        // Restar bloqueos (vacaciones, bloqueos) y citas bloqueantes, en minutos locales.
        $busy = [];
        foreach ($exceptions as $exception) {
            if ($exception->type === ScheduleExceptionType::Holiday) {
                continue;
            }
            $busy[] = [$this->localMinutes($exception->starts_at, $day), $this->localMinutes($exception->ends_at, $day)];
        }

        $appointments = Appointment::query()
            ->where('dentist_id', $dentist->id)
            ->whereIn('status', array_map(fn (AppointmentStatus $s) => $s->value, AppointmentStatus::blocking()))
            ->where('starts_at', '<', $dayEnd)
            ->where('ends_at', '>', $dayStart)
            ->get();
        foreach ($appointments as $appointment) {
            $busy[] = [$this->localMinutes($appointment->starts_at, $day), $this->localMinutes($appointment->ends_at, $day)];
        }

        $starts = [];
        foreach ($intervals as [$s, $e]) {
            for ($m = $s; $m + $duration <= $e; $m += $slotMinutes) {
                $overlaps = collect($busy)->contains(fn (array $b) => $m < $b[1] && $m + $duration > $b[0]);
                if ($overlaps) {
                    continue;
                }
                $start = CarbonImmutable::parse($day->format('Y-m-d').' 00:00', ClinicClock::timezone())->addMinutes($m);
                if ($start->lt($earliest)) {
                    continue;
                }
                $starts[] = $start;
            }
        }

        return $this->withRoomFree($starts, $duration);
    }

    /**
     * Si hay sillones activos, el inicio debe tener al menos uno libre (la reserva lo asigna).
     *
     * @param  list<CarbonImmutable>  $starts
     * @return list<CarbonImmutable>
     */
    private function withRoomFree(array $starts, int $duration): array
    {
        $rooms = Room::query()->where('is_active', true)->count();

        if ($rooms === 0) {
            return $starts;
        }

        return array_values(array_filter($starts, function (CarbonImmutable $start) use ($duration, $rooms): bool {
            $end = $start->addMinutes($duration)->utc();
            $startUtc = $start->utc();
            $busyRooms = Appointment::query()
                ->whereNotNull('room_id')
                ->whereIn('status', array_map(fn (AppointmentStatus $s) => $s->value, AppointmentStatus::blocking()))
                ->where('starts_at', '<', $end)
                ->where('ends_at', '>', $startUtc)
                ->distinct()
                ->count('room_id');

            return $busyRooms < $rooms;
        }));
    }

    private function minutes(mixed $time): int
    {
        $value = $time instanceof \DateTimeInterface ? $time->format('H:i:s') : substr((string) $time, 0, 8);
        [$h, $m] = array_map('intval', explode(':', $value));

        return $h * 60 + $m;
    }

    private function localMinutes(mixed $utc, CarbonImmutable $day): int
    {
        $local = ClinicClock::toLocal($utc);

        if ($local->toDateString() < $day->format('Y-m-d')) {
            return 0;
        }
        if ($local->toDateString() > $day->format('Y-m-d')) {
            return 24 * 60;
        }

        return $local->hour * 60 + $local->minute;
    }
}

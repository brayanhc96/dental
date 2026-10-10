<?php

namespace App\Services;

use App\Enums\ScheduleExceptionType;
use App\Models\ProfessionalSchedule;
use App\Models\ScheduleException;
use App\Models\User;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;

final class AvailabilityService
{
    public function isWithinWorkingHours(User $dentist, CarbonImmutable $startUtc, CarbonImmutable $endUtc): ?string
    {
        $start = ClinicClock::toLocal($startUtc);
        $end = ClinicClock::toLocal($endUtc);
        $day = $this->dayName($start->dayOfWeekIso);

        $holiday = ScheduleException::query()
            ->where('clinic_id', $dentist->clinic_id)
            ->where('starts_at', '<', $endUtc)
            ->where('ends_at', '>', $startUtc)
            ->whereIn('type', [ScheduleExceptionType::Holiday, ScheduleExceptionType::Vacation, ScheduleExceptionType::Block])
            ->where(function ($query) use ($dentist): void {
                $query->whereNull('user_id')->orWhere('user_id', $dentist->id);
            })
            ->first();

        if ($holiday !== null && $holiday->type === ScheduleExceptionType::Holiday) {
            return 'Ese día es feriado: '.$holiday->reason.'.';
        }

        if ($holiday !== null) {
            return 'El Dr(a). '.$dentist->name.' no atiende el '.$day.' a esa hora. Su horario es de '.$this->rangeText($dentist, $start->dayOfWeekIso).'.';
        }

        $startTime = $start->format('H:i:s');
        $endTime = $end->format('H:i:s');
        $sameDay = $start->toDateString() === $end->toDateString();

        $inside = $sameDay && ProfessionalSchedule::query()
            ->where('clinic_id', $dentist->clinic_id)
            ->where('user_id', $dentist->id)
            ->where('weekday', $start->dayOfWeekIso)
            ->get()
            ->contains(fn (ProfessionalSchedule $turn) => $startTime >= $this->asTime($turn->start_time) && $endTime <= $this->asTime($turn->end_time));

        $clinicOk = $sameDay && app(ClinicHoursGuard::class)->contains((int) $dentist->clinic_id, $start->dayOfWeekIso, $startTime, $endTime);

        if ($inside && $clinicOk) {
            return null;
        }

        return 'El Dr(a). '.$dentist->name.' no atiende el '.$day.' a esa hora. Su horario es de '.$this->rangeText($dentist, $start->dayOfWeekIso).'.';
    }

    /**
     * @return list<array{start: string, end: string}>
     */
    public function slots(User $dentist, string $date): array
    {
        return [];
    }

    private function rangeText(User $dentist, int $weekday): string
    {
        $turns = ProfessionalSchedule::query()
            ->where('user_id', $dentist->id)
            ->where('weekday', $weekday)
            ->orderBy('start_time')
            ->get();

        if ($turns->isEmpty()) {
            return '— a —';
        }

        return $turns->map(fn (ProfessionalSchedule $turn) => substr($this->asTime($turn->start_time), 0, 5).' a '.substr($this->asTime($turn->end_time), 0, 5))->implode(' y de ');
    }

    private function dayName(int $iso): string
    {
        return [1 => 'lunes', 2 => 'martes', 3 => 'miércoles', 4 => 'jueves', 5 => 'viernes', 6 => 'sábado', 7 => 'domingo'][$iso];
    }

    private function asTime(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('H:i:s');
        }

        return substr((string) $value, 0, 8);
    }
}

<?php

namespace App\Services;

use App\Models\ClinicHour;

final class ClinicHoursGuard
{
    public function overlaps(int $clinicId, int $weekday, string $startTime, string $endTime, ?int $ignoreId = null): bool
    {
        if ($endTime <= $startTime) {
            return true;
        }

        $query = ClinicHour::query()
            ->where('clinic_id', $clinicId)
            ->where('weekday', $weekday);

        if ($ignoreId !== null) {
            $query->whereKeyNot($ignoreId);
        }

        foreach ($query->get() as $turn) {
            $turnStart = $this->asTime($turn->start_time);
            $turnEnd = $this->asTime($turn->end_time);

            if ($startTime < $turnEnd && $endTime > $turnStart) {
                return true;
            }
        }

        return false;
    }

    public function contains(int $clinicId, int $weekday, string $startTime, string $endTime): bool
    {
        if ($endTime <= $startTime) {
            return false;
        }

        return ClinicHour::query()
            ->where('clinic_id', $clinicId)
            ->where('weekday', $weekday)
            ->get()
            ->contains(function (ClinicHour $turn) use ($startTime, $endTime): bool {
                return $startTime >= $this->asTime($turn->start_time)
                    && $endTime <= $this->asTime($turn->end_time);
            });
    }

    private function asTime(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('H:i:s');
        }

        return substr((string) $value, 0, 8);
    }
}

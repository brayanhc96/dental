<?php

namespace App\Services;

use App\Models\Appointment;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Genera calendarios iCalendar (RFC 5545). Horas en UTC (sufijo Z) para evitar VTIMEZONE.
 */
class IcsService
{
    public function forAppointment(Appointment $appointment): string
    {
        return $this->calendar([$appointment], 'Cita');
    }

    /**
     * @param  Collection<int, Appointment>  $appointments
     */
    public function forFeed(Collection $appointments, string $name): string
    {
        return $this->calendar($appointments->all(), $name);
    }

    /**
     * @param  iterable<Appointment>  $appointments
     */
    private function calendar(iterable $appointments, string $name): string
    {
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Clinica Dental//Agenda//ES',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:'.$this->escape($name),
            'X-WR-TIMEZONE:America/Lima',
        ];

        foreach ($appointments as $appointment) {
            array_push($lines, ...$this->event($appointment));
        }

        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map($this->fold(...), $lines))."\r\n";
    }

    /**
     * @return list<string>
     */
    private function event(Appointment $appointment): array
    {
        $patient = $appointment->patient?->full_name ?? 'Paciente';
        $summary = $appointment->service?->name
            ? $patient.' · '.$appointment->service->name
            : $patient;

        $description = array_filter([
            $appointment->reason ? 'Motivo: '.$appointment->reason : null,
            'Estado: '.$appointment->status->label(),
            $appointment->dentist?->name ? 'Profesional: '.$appointment->dentist->name : null,
        ]);

        $lines = [
            'BEGIN:VEVENT',
            'UID:cita-'.$appointment->id.'@clinica-dental.local',
            'DTSTAMP:'.$this->utc($appointment->updated_at ?? now()),
            'DTSTART:'.$this->utc($appointment->starts_at),
            'DTEND:'.$this->utc($appointment->ends_at),
            'SUMMARY:'.$this->escape($summary),
            'DESCRIPTION:'.$this->escape(implode("\n", $description)),
        ];

        if ($appointment->room?->name) {
            $lines[] = 'LOCATION:'.$this->escape($appointment->room->name);
        }

        $lines[] = 'STATUS:'.($appointment->status->value === 'cancelled' ? 'CANCELLED' : 'CONFIRMED');
        $lines[] = 'END:VEVENT';

        return $lines;
    }

    private function utc(\DateTimeInterface $date): string
    {
        return CarbonImmutable::instance(Carbon::instance($date))->utc()->format('Ymd\THis\Z');
    }

    private function escape(string $text): string
    {
        return str_replace(
            ['\\', ';', ',', "\r\n", "\n", "\r"],
            ['\\\\', '\\;', '\\,', '\\n', '\\n', '\\n'],
            $text,
        );
    }

    /** Pliega líneas a 75 octetos sin partir caracteres UTF-8. */
    private function fold(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }

        $out = '';
        $current = '';
        $limit = 75;

        foreach (mb_str_split($line) as $char) {
            if (strlen($current) + strlen($char) > $limit) {
                $out .= $current."\r\n ";
                $current = '';
                $limit = 74;
            }
            $current .= $char;
        }

        return $out.$current;
    }
}

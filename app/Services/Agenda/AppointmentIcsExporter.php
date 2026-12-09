<?php

namespace App\Services\Agenda;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Clinic;
use Carbon\CarbonImmutable;

/**
 * Exporta una cita como archivo iCalendar (RFC 5545) con un único VEVENT, igual que DentalPin
 * (`agenda/ics.py`). Hecho a mano: CRLF, plegado a 75 octetos sin partir UTF-8, escape de TEXT,
 * horas en UTC (`...Z`) y UID estable. Sin datos clínicos: servicio, paciente y profesional.
 */
final class AppointmentIcsExporter
{
    public const PRODID = '-//Clinica Dental//Agenda//ES';

    public function export(Appointment $appointment, ?CarbonImmutable $now = null): string
    {
        $appointment->loadMissing(['patient', 'dentist', 'service', 'clinic']);

        $stamp = $this->utc($now ?? CarbonImmutable::now());
        $summary = trim((string) $appointment->service?->name) !== '' ? (string) $appointment->service?->name : 'Cita dental';

        $description = [];
        if ($appointment->patient !== null) {
            $description[] = 'Paciente: '.$appointment->patient->full_name;
        }
        if ($appointment->dentist !== null) {
            $description[] = 'Profesional: '.trim(($appointment->dentist->title_prefix ?? '').' '.$appointment->dentist->name);
        }

        $cancelled = in_array($appointment->status, [AppointmentStatus::Cancelled, AppointmentStatus::NoShow], true);

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:'.self::PRODID,
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:'.$this->uid($appointment),
            'DTSTAMP:'.$stamp,
            'DTSTART:'.$this->utc($appointment->startsAtUtc()),
            'DTEND:'.$this->utc($appointment->endsAtUtc()),
            'SUMMARY:'.$this->escape($summary),
        ];
        if ($description !== []) {
            $lines[] = 'DESCRIPTION:'.$this->escape(implode("\n", $description));
        }
        $lines[] = 'LOCATION:'.$this->escape($this->location($appointment->clinic));
        $lines[] = 'STATUS:'.($cancelled ? 'CANCELLED' : 'CONFIRMED');
        $lines[] = 'END:VEVENT';
        $lines[] = 'END:VCALENDAR';

        $folded = [];
        foreach ($lines as $line) {
            array_push($folded, ...$this->fold($line));
        }

        return implode("\r\n", $folded)."\r\n";
    }

    public function filename(Appointment $appointment): string
    {
        $code = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $appointment->public_code) ?: (string) $appointment->id;

        return 'cita-'.$code.'.ics';
    }

    /** Escapa un valor TEXT (RFC 5545 §3.3.11). */
    public function escape(string $value): string
    {
        return str_replace(
            ['\\', ';', ',', "\r\n", "\n"],
            ['\\\\', '\\;', '\\,', '\\n', '\\n'],
            $value,
        );
    }

    /**
     * Pliega una línea a 75 octetos; las de continuación empiezan con un espacio.
     *
     * @return list<string>
     */
    public function fold(string $line): array
    {
        if (strlen($line) <= 75) {
            return [$line];
        }

        $out = [];
        $rest = $line;
        $first = true;
        while ($rest !== '') {
            $limit = $first ? 75 : 74;
            $chunk = substr($rest, 0, $limit);
            // Nunca cortar dentro de una secuencia UTF-8 multibyte.
            while ($chunk !== '' && strlen($chunk) < strlen($rest) && (ord($rest[strlen($chunk)]) & 0xC0) === 0x80) {
                $chunk = substr($chunk, 0, -1);
            }
            $out[] = ($first ? '' : ' ').$chunk;
            $rest = (string) substr($rest, strlen($chunk));
            $first = false;
        }

        return $out;
    }

    private function utc(CarbonImmutable $moment): string
    {
        return $moment->utc()->format('Ymd\THis\Z');
    }

    private function uid(Appointment $appointment): string
    {
        $host = parse_url((string) config('app.url'), PHP_URL_HOST);

        return 'cita-'.$appointment->id.'@'.(is_string($host) && $host !== '' ? $host : 'localhost');
    }

    private function location(?Clinic $clinic): string
    {
        if ($clinic === null) {
            return '';
        }

        $parts = array_filter([
            (string) $clinic->trade_name,
            (string) $clinic->fiscal_address,
        ], fn (string $part): bool => trim($part) !== '');

        return implode(', ', $parts);
    }
}

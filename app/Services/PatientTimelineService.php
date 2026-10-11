<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Enums\PaymentStatus;
use App\Models\Appointment;
use App\Models\ClinicalNote;
use App\Models\Patient;
use App\Models\PatientFile;
use App\Models\Payment;
use App\Models\Quote;
use App\Models\User;
use App\Support\ClinicClock;
use App\Support\MoneyFormatter;
use Illuminate\Support\Carbon;

/**
 * Línea de tiempo del paciente (Oleada 7). Solo metadatos: nunca el cuerpo de notas ni contenido de archivos.
 * Cada tipo de evento exige el permiso que da acceso a su origen. Las consultas usan BelongsToClinic (sin datos de otra clínica).
 */
final class PatientTimelineService
{
    /**
     * @return list<array{at: Carbon, type: string, label: string, detail: ?string}>
     */
    public function for(Patient $patient, User $viewer, int $limit = 60): array
    {
        $events = [];

        if ($viewer->can('appointments.view_own') || $viewer->can('appointments.view_all')) {
            $appointments = Appointment::query()->visibleTo($viewer)->where('patient_id', $patient->id)->orderByDesc('id')->limit(40)->get();
            foreach ($appointments as $appointment) {
                $when = ClinicClock::toLocal($appointment->starts_at)->format('d/m/Y H:i');
                $events[] = $this->event($appointment->created_at, 'appointment', 'Cita registrada', $when.' · '.$appointment->status->label());
                if ($appointment->status === AppointmentStatus::Completed && $appointment->completed_at) {
                    $events[] = $this->event($appointment->completed_at, 'appointment', 'Cita atendida', $when);
                }
                if ($appointment->status === AppointmentStatus::Cancelled && $appointment->cancelled_at) {
                    $events[] = $this->event($appointment->cancelled_at, 'appointment', 'Cita cancelada', $when);
                }
            }
        }

        if ($viewer->can('payments.view')) {
            $payments = Payment::query()->where('patient_id', $patient->id)->orderByDesc('id')->limit(40)->get();
            foreach ($payments as $payment) {
                $events[] = $this->event($payment->paid_at, 'payment', 'Cobro registrado', $payment->number.' · '.MoneyFormatter::format($payment->amount));
                if ($payment->status === PaymentStatus::Voided && $payment->voided_at) {
                    $events[] = $this->event($payment->voided_at, 'payment', 'Cobro anulado', $payment->number);
                }
            }
        }

        if ($viewer->can('clinical.view')) {
            $notes = ClinicalNote::query()->where('patient_id', $patient->id)->whereNotNull('signed_at')->orderByDesc('id')->limit(40)->get();
            foreach ($notes as $note) {
                // Solo metadato: tipo de nota. El cuerpo nunca sale de aquí.
                $events[] = $this->event($note->signed_at, 'clinical_note', 'Nota clínica firmada', null);
            }

            $files = PatientFile::query()->where('patient_id', $patient->id)->orderByDesc('id')->limit(40)->get();
            foreach ($files as $file) {
                $events[] = $this->event($file->created_at, 'file', 'Archivo subido', $file->category->label());
            }
        }

        if ($viewer->can('quotes.view')) {
            $quotes = Quote::query()->where('patient_id', $patient->id)->orderByDesc('id')->limit(40)->get();
            foreach ($quotes as $quote) {
                $label = $quote->number.' v'.$quote->version.' · '.MoneyFormatter::format($quote->total);
                if ($quote->sent_at) {
                    $events[] = $this->event($quote->sent_at, 'quote', 'Presupuesto enviado', $label);
                }
                if ($quote->accepted_at) {
                    $events[] = $this->event($quote->accepted_at, 'quote', 'Presupuesto aceptado', $label);
                }
            }
        }

        usort($events, fn (array $a, array $b) => $b['at']->getTimestamp() <=> $a['at']->getTimestamp());

        return array_slice($events, 0, $limit);
    }

    /** @return array{at: Carbon, type: string, label: string, detail: ?string} */
    private function event(mixed $at, string $type, string $label, ?string $detail): array
    {
        return [
            'at' => Carbon::parse($at)->setTimezone(ClinicClock::timezone()),
            'type' => $type,
            'label' => $label,
            'detail' => $detail,
        ];
    }
}

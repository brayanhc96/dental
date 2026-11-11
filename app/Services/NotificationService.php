<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Enums\NotificationEvent;
use App\Enums\RecallStatus;
use App\Jobs\SendNotificationEmail;
use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\NotificationLog;
use App\Models\Patient;
use App\Models\Quote;
use App\Models\Recall;
use App\Support\ClinicClock;
use App\Support\ClinicContext;
use App\Support\NotificationSettings;
use App\Support\WhatsAppLink;
use Illuminate\Database\Eloquent\Model;

/**
 * Notificaciones automáticas por correo (Brief H). El texto sale de MessageTemplate (misma fuente que WhatsApp);
 * el envío real ocurre en SendNotificationEmail (cola database). WhatsApp queda como enlace manual.
 */
final class NotificationService
{
    /** Tope por corrida del comando programado (evita ráfagas en el SMTP compartido). */
    public const BATCH_LIMIT = 200;

    public function __construct(private readonly MessageRenderer $renderer) {}

    public function appointmentEvent(NotificationEvent $event, Appointment $appointment): ?NotificationLog
    {
        return ClinicContext::run((int) $appointment->clinic_id, function () use ($event, $appointment): ?NotificationLog {
            $patient = Patient::query()->find($appointment->patient_id);
            if ($patient === null) {
                return null;
            }

            $appointment->loadMissing(['dentist', 'service']);
            $doctor = $appointment->dentist?->name;

            return $this->notify($event, $patient, [
                'cuando' => ClinicClock::toLocal($appointment->starts_at)->format('d/m/Y H:i'),
                'servicio' => $appointment->service?->name ?? ($appointment->reason ?: 'consulta'),
                'doctor' => $doctor !== null ? 'Dr(a). '.$doctor : 'su odontólogo',
            ], $appointment, dedupe: $event === NotificationEvent::AppointmentReminder);
        });
    }

    public function quoteSent(Quote $quote): ?NotificationLog
    {
        return ClinicContext::run((int) $quote->clinic_id, function () use ($quote): ?NotificationLog {
            $patient = Patient::query()->find($quote->patient_id);
            if ($patient === null) {
                return null;
            }

            return $this->notify(NotificationEvent::QuoteSent, $patient, [
                'cuando' => $quote->expires_at !== null ? ClinicClock::toLocal($quote->expires_at)->format('d/m/Y') : '',
                'servicio' => 'presupuesto '.$quote->number,
            ], $quote);
        });
    }

    public function recallEvent(NotificationEvent $event, Recall $recall): ?NotificationLog
    {
        return ClinicContext::run((int) $recall->clinic_id, function () use ($event, $recall): ?NotificationLog {
            $patient = Patient::query()->find($recall->patient_id);
            if ($patient === null) {
                return null;
            }

            $when = $recall->due_date !== null
                ? $recall->due_date->format('d/m/Y')
                : $recall->due_month->format('m/Y');

            return $this->notify($event, $patient, ['cuando' => $when], $recall, dedupe: $event === NotificationEvent::RecallDue);
        });
    }

    /**
     * Cita en las próximas 24 h, sin recordatorio previo. Corre dentro del contexto de una clínica.
     * Citas recién creadas (menos de 2 h) esperan: ya recibieron el correo de «cita creada».
     */
    public function sendAppointmentReminders(): int
    {
        $clinic = Clinic::query()->find(ClinicContext::id());
        if (! NotificationSettings::for($clinic)->eventEnabled(NotificationEvent::AppointmentReminder)) {
            return 0;
        }

        $now = now();
        $appointments = Appointment::query()
            ->whereIn('status', [AppointmentStatus::Scheduled->value, AppointmentStatus::Confirmed->value])
            ->whereNull('reminder_sent_at')
            ->where('starts_at', '>', $now)
            ->where('starts_at', '<=', $now->copy()->addHours(24))
            ->where('created_at', '<=', $now->copy()->subHours(2))
            ->orderBy('starts_at')
            ->limit(self::BATCH_LIMIT)
            ->get();

        foreach ($appointments as $appointment) {
            $this->appointmentEvent(NotificationEvent::AppointmentReminder, $appointment);
            // update() directo: no dispara el observer de reprogramación.
            Appointment::query()->whereKey($appointment->id)->update(['reminder_sent_at' => now()]);
        }

        return $appointments->count();
    }

    /** Recalls activos que ya vencieron y aún no recibieron el aviso. Dentro del contexto de una clínica. */
    public function sendRecallDueNotices(): int
    {
        $clinic = Clinic::query()->find(ClinicContext::id());
        if (! NotificationSettings::for($clinic)->eventEnabled(NotificationEvent::RecallDue)) {
            return 0;
        }

        $today = ClinicClock::today();
        $recalls = Recall::query()
            ->whereIn('status', [RecallStatus::Pending->value, RecallStatus::ContactedNoAnswer->value])
            ->whereNull('linked_appointment_id')
            ->where('due_month', '<=', $today->startOfMonth()->toDateString())
            ->where(fn ($query) => $query->whereNull('due_date')->orWhere('due_date', '<=', $today->toDateString()))
            ->orderBy('due_month')
            ->limit(self::BATCH_LIMIT)
            ->get();

        $sent = 0;
        foreach ($recalls as $recall) {
            if ($this->recallEvent(NotificationEvent::RecallDue, $recall)?->status === NotificationLog::QUEUED) {
                $sent++;
            }
        }

        return $sent;
    }

    /** Enlace wa.me para enviar a mano el mismo texto de una plantilla (null si no hay celular o plantilla). */
    public function whatsappLink(Patient $patient, string $templateKey, array $values = []): ?string
    {
        $body = $this->renderer->bodyFor($templateKey);
        if ($body === null) {
            return null;
        }

        return WhatsAppLink::url($patient->phone_e164, $this->tidy($this->renderer->render($body, $this->baseValues($patient) + $values)));
    }

    /**
     * @param  array<string, string>  $values
     */
    private function notify(NotificationEvent $event, Patient $patient, array $values, Model $subject, bool $dedupe = false): ?NotificationLog
    {
        $clinic = Clinic::query()->find($patient->clinic_id);
        if (! NotificationSettings::for($clinic)->eventEnabled($event)) {
            return null;
        }

        if ($dedupe && NotificationLog::query()
            ->where('event', $event->value)
            ->where('notifiable_type', $subject->getTable())
            ->where('notifiable_id', $subject->getKey())
            ->whereIn('status', [NotificationLog::QUEUED, NotificationLog::SENT, NotificationLog::SKIPPED])
            ->exists()) {
            return null;
        }

        $body = $this->renderer->bodyFor($event->templateKey());
        if ($body === null) {
            return null;
        }

        $skip = match (true) {
            $patient->do_not_contact => 'Paciente marcado como no contactar.',
            ! $patient->email_opt_in => 'Paciente no desea correos.',
            blank($patient->email) => 'Paciente sin correo.',
            default => null,
        };

        $log = (new NotificationLog)->forceFill([
            'clinic_id' => $patient->clinic_id,
            'patient_id' => $patient->id,
            'event' => $event->value,
            'channel' => 'email',
            'recipient' => $skip === null ? $patient->email : null,
            'subject' => $event->subject(),
            'status' => $skip === null ? NotificationLog::QUEUED : NotificationLog::SKIPPED,
            'error' => $skip,
            'notifiable_type' => $subject->getTable(),
            'notifiable_id' => $subject->getKey(),
        ]);
        $log->save();

        if ($skip === null) {
            $text = $this->tidy($this->renderer->render($body, $this->baseValues($patient, $clinic) + $values));

            SendNotificationEmail::dispatch((int) $patient->clinic_id, (int) $log->id, $event->subject(), $text)->afterCommit();
        }

        return $log;
    }

    /** @return array<string, string> */
    private function baseValues(Patient $patient, ?Clinic $clinic = null): array
    {
        $clinic ??= Clinic::query()->find($patient->clinic_id);
        $first = explode(' ', trim((string) $patient->first_names))[0];

        return [
            'paciente' => filled($patient->preferred_name) ? (string) $patient->preferred_name : $first,
            'clinica' => (string) ($clinic?->trade_name ?? config('app.name')),
            'cuando' => '',
            'servicio' => '',
            'doctor' => '',
            'enlace' => $clinic?->online_booking_enabled ? url('/reservar') : '',
        ];
    }

    /** Limpia espacios dobles y cierres huecos que deja una variable vacía. */
    private function tidy(string $text): string
    {
        $text = preg_replace('/[ \t]{2,}/', ' ', $text) ?? $text;
        $text = preg_replace('/\s+([.,;:])/u', '$1', $text) ?? $text;

        return trim(rtrim(trim($text), ':'));
    }
}

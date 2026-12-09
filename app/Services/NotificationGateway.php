<?php

namespace App\Services;

use App\Enums\CommunicationStatus;
use App\Enums\NotificationType;
use App\Jobs\SendCommunicationMessageJob;
use App\Models\Appointment;
use App\Models\CommunicationMessage;
use App\Models\MessageTemplate;
use App\Models\Patient;
use App\Support\ClinicContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Cola de salida de correos (réplica de DentalPin `NotificationGateway`):
 * enqueue = deduplicar → «no contactar» → consentimiento → correo del paciente → fila «en cola».
 * El envío nunca ocurre dentro de la petición: lo hace un job en cola (y el barrido programado reintenta).
 */
final class NotificationGateway
{
    public const BACKOFF_CAP_SECONDS = 3600;

    public const DISPATCH_BATCH = 50;

    public function __construct(
        private readonly NotificationSettingsService $settings,
        private readonly MessageRenderer $renderer,
    ) {}

    /** Reintentos: 1 min, 2 min, 4 min… hasta 1 h. */
    public static function backoffSeconds(int $attempts): int
    {
        return min(60 * (2 ** max(0, $attempts - 1)), self::BACKOFF_CAP_SECONDS);
    }

    /**
     * Deja un correo en cola (o una fila «omitido» con el motivo). Null si ya existía uno con la misma clave.
     *
     * @param  array<string, string>  $values  variables de MessageRenderer sin llaves (paciente, clinica, cuando...)
     * @param  array<string, mixed>  $meta  datos extra para el registro (p. ej. appointment_id)
     */
    public function enqueue(
        int $clinicId,
        NotificationType $type,
        ?Patient $patient,
        array $values,
        ?string $triggeredByEvent = null,
        ?string $dedupKey = null,
        bool $force = false,
        ?int $triggeredByUserId = null,
        array $meta = [],
    ): ?CommunicationMessage {
        if ($dedupKey !== null && $this->messages($clinicId)->where('dedup_key', $dedupKey)->exists()) {
            return null;
        }

        $address = trim((string) ($patient->email ?? ''));
        $skip = fn (string $reason) => $this->persist($clinicId, $type, $patient, $address, CommunicationStatus::Skipped, [
            'error_message' => $reason,
            'triggered_by_event' => $triggeredByEvent,
            'triggered_by_user_id' => $triggeredByUserId,
            'dedup_key' => $dedupKey,
            'context_data' => $meta + $values,
        ]);

        // «No contactar» bloquea siempre, incluso en envíos manuales.
        if ($patient !== null && $patient->do_not_contact) {
            return $skip('do_not_contact');
        }

        if (! $force) {
            [$should, $reason] = $this->settings->shouldSend($clinicId, $type, $patient);
            if (! $should) {
                return $skip($reason);
            }
        }

        if ($address === '' || filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
            return $skip('no_viable_channel');
        }

        $template = MessageTemplate::query()
            ->withoutGlobalScope('clinic')
            ->where('clinic_id', $clinicId)
            ->where('key', $type->templateKey())
            ->first();
        if ($template !== null && ! $template->is_active) {
            return $skip('template_disabled');
        }

        $body = $this->renderer->render($template->body ?? $type->defaultBody(), $values);
        $subject = $this->renderer->render($type->defaultSubject(), $values);

        $message = $this->persist($clinicId, $type, $patient, $address, CommunicationStatus::Queued, [
            'subject' => mb_substr($subject, 0, 255),
            'body_text' => $body,
            'next_attempt_at' => now(),
            'triggered_by_event' => $triggeredByEvent,
            'triggered_by_user_id' => $triggeredByUserId,
            'dedup_key' => $dedupKey,
            'context_data' => $meta + $values,
        ]);

        if ($message !== null) {
            $id = (int) $message->id;
            DB::afterCommit(fn () => SendCommunicationMessageJob::dispatch($clinicId, $id));
        }

        return $message;
    }

    /** Envía los correos pendientes o por reintentar de todas las clínicas. Devuelve cuántos intentó. */
    public function dispatchDue(int $limit = self::DISPATCH_BATCH): int
    {
        $ids = CommunicationMessage::query()
            ->withoutGlobalScope('clinic')
            ->whereIn('status', [CommunicationStatus::Queued->value, CommunicationStatus::Failed->value])
            ->whereColumn('attempts', '<', 'max_attempts')
            ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit($limit)
            ->get(['id', 'clinic_id']);

        foreach ($ids as $row) {
            ClinicContext::run((int) $row->clinic_id, fn () => $this->dispatchOne((int) $row->clinic_id, (int) $row->id));
        }

        return $ids->count();
    }

    /** Envía un correo. Lo «reclama» con un UPDATE condicional para que dos procesos no lo manden doble. */
    public function dispatchOne(int $clinicId, int $messageId): void
    {
        $claimed = $this->messages($clinicId)
            ->whereKey($messageId)
            ->whereIn('status', [CommunicationStatus::Queued->value, CommunicationStatus::Failed->value])
            ->whereColumn('attempts', '<', 'max_attempts')
            ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->update([
                'status' => CommunicationStatus::Sending->value,
                'attempts' => DB::raw('attempts + 1'),
                'updated_at' => now(),
            ]);

        if ($claimed !== 1) {
            return;
        }

        /** @var CommunicationMessage $message */
        $message = $this->messages($clinicId)->findOrFail($messageId);

        try {
            Mail::raw((string) $message->body_text, function (Message $mail) use ($message): void {
                $mail->to($message->to_address)->subject((string) $message->subject);
            });
        } catch (Throwable $e) {
            report($e);
            $this->markFailed($message, $e->getMessage());

            return;
        }

        $message->forceFill([
            'status' => CommunicationStatus::Sent,
            'sent_at' => now(),
            'provider' => (string) config('mail.default'),
            'error_message' => null,
        ])->save();

        $this->afterSent($message);
    }

    /** Reintento manual desde el registro: vuelve a poner en cola un correo fallido. */
    public function retry(CommunicationMessage $message): bool
    {
        if ($message->status !== CommunicationStatus::Failed) {
            return false;
        }

        $message->forceFill([
            'status' => CommunicationStatus::Queued,
            'next_attempt_at' => now(),
            'max_attempts' => max($message->max_attempts, $message->attempts + 1),
        ])->save();

        $clinicId = (int) $message->clinic_id;
        $id = (int) $message->id;
        DB::afterCommit(fn () => SendCommunicationMessageJob::dispatch($clinicId, $id));

        return true;
    }

    private function markFailed(CommunicationMessage $message, string $error): void
    {
        $message->refresh();
        $message->forceFill([
            'status' => CommunicationStatus::Failed,
            'error_message' => mb_substr($error, 0, 2000),
            'next_attempt_at' => $message->attempts < $message->max_attempts
                ? now()->addSeconds(self::backoffSeconds($message->attempts))
                : null,
        ])->save();
    }

    /** Recordatorio enviado: marca la cita (columna existente `reminder_sent_at`). */
    private function afterSent(CommunicationMessage $message): void
    {
        $appointmentId = $message->context_data['appointment_id'] ?? null;
        if ($message->template_key !== NotificationType::AppointmentReminder->value || ! is_numeric($appointmentId)) {
            return;
        }

        Appointment::query()
            ->withoutGlobalScopes()
            ->where('clinic_id', $message->clinic_id)
            ->whereKey((int) $appointmentId)
            ->update(['reminder_sent_at' => now()]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function persist(int $clinicId, NotificationType $type, ?Patient $patient, string $address, CommunicationStatus $status, array $attributes): ?CommunicationMessage
    {
        try {
            return CommunicationMessage::query()->withoutGlobalScope('clinic')->create($attributes + [
                'clinic_id' => $clinicId,
                'channel' => 'email',
                'to_address' => mb_substr($address, 0, 255),
                'patient_id' => $patient?->id,
                'template_key' => $type->value,
                'status' => $status,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Otro proceso dejó el mismo aviso (misma clave) un instante antes.
            return null;
        }
    }

    /**
     * @return Builder<CommunicationMessage>
     */
    private function messages(int $clinicId)
    {
        return CommunicationMessage::query()->withoutGlobalScope('clinic')->where('clinic_id', $clinicId);
    }
}

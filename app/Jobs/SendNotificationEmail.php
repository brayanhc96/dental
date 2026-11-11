<?php

namespace App\Jobs;

use App\Mail\NotificationMail;
use App\Models\Clinic;
use App\Models\NotificationLog;
use App\Queue\Middleware\ApplyClinicContext;
use App\Support\NotificationSettings;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Envía un correo de notificación en cola (database) con el SMTP de la clínica, o el del sistema si no hay uno. */
class SendNotificationEmail implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /** Sin reintentos automáticos: un reintento tras un fallo parcial duplicaría el correo. */
    public int $tries = 1;

    public function __construct(
        public int $clinicId,
        public int $logId,
        public string $subjectLine,
        public string $body,
    ) {}

    /**
     * @return list<class-string|object>
     */
    public function middleware(): array
    {
        return [new ApplyClinicContext];
    }

    public function handle(): void
    {
        $log = NotificationLog::query()->find($this->logId);

        if ($log === null || $log->status !== NotificationLog::QUEUED || blank($log->recipient)) {
            return;
        }

        $clinic = Clinic::query()->find($this->clinicId);
        $settings = NotificationSettings::for($clinic);

        try {
            $mailer = $this->mailerFor($settings);
            $smtp = $settings->smtp();

            Mail::mailer($mailer)->to($log->recipient)->send(new NotificationMail(
                $this->subjectLine,
                $this->body,
                (string) ($clinic?->trade_name ?? config('app.name')),
                $smtp['from_address'] !== '' ? $smtp['from_address'] : null,
                $smtp['from_name'] !== '' ? $smtp['from_name'] : null,
                $clinic?->email,
            ));

            $log->forceFill(['status' => NotificationLog::SENT, 'sent_at' => now(), 'error' => null])->save();
        } catch (Throwable $e) {
            $log->forceFill([
                'status' => NotificationLog::FAILED,
                'error' => mb_substr($e->getMessage(), 0, 250),
            ])->save();
        }
    }

    /** Registra en caliente el mailer SMTP de la clínica (la contraseña viene descifrada solo en memoria). */
    private function mailerFor(NotificationSettings $settings): ?string
    {
        if (! $settings->hasSmtp()) {
            return null;
        }

        $smtp = $settings->smtp();

        config(['mail.mailers.clinic' => [
            'transport' => 'smtp',
            'scheme' => $smtp['encryption'] === 'ssl' ? 'smtps' : 'smtp',
            'host' => $smtp['host'],
            'port' => $smtp['port'],
            'username' => $smtp['username'] !== '' ? $smtp['username'] : null,
            'password' => $smtp['password'] !== '' ? $smtp['password'] : null,
            'timeout' => 15,
        ]]);
        Mail::purge('clinic');

        return 'clinic';
    }
}

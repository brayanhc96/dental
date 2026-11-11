<?php

namespace App\Support;

use App\Enums\NotificationEvent;
use App\Models\Clinic;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Ajustes de notificaciones por clínica, dentro de clinics.settings['notifications'].
 * La contraseña SMTP se guarda cifrada (APP_KEY) en la BD; jamás en git ni en texto plano.
 */
final class NotificationSettings
{
    /** @param  array<string, mixed>  $data */
    private function __construct(private readonly array $data) {}

    public static function for(?Clinic $clinic): self
    {
        $settings = $clinic?->settings;
        $data = is_array($settings) && is_array($settings['notifications'] ?? null) ? $settings['notifications'] : [];

        return new self($data);
    }

    /** Interruptor general: apagado por defecto hasta que la clínica lo active. */
    public function enabled(): bool
    {
        return (bool) ($this->data['enabled'] ?? false);
    }

    public function eventEnabled(NotificationEvent $event): bool
    {
        return $this->enabled() && (bool) ($this->data['events'][$event->value] ?? true);
    }

    /** Preferencia guardada del evento, sin importar el interruptor general (para la pantalla de ajustes). */
    public function eventPreference(NotificationEvent $event): bool
    {
        return (bool) ($this->data['events'][$event->value] ?? true);
    }

    /** @return array{host: string, port: int, username: string, password: string, encryption: string, from_address: string, from_name: string} */
    public function smtp(): array
    {
        $smtp = is_array($this->data['smtp'] ?? null) ? $this->data['smtp'] : [];

        return [
            'host' => (string) ($smtp['host'] ?? ''),
            'port' => (int) ($smtp['port'] ?? 587),
            'username' => (string) ($smtp['username'] ?? ''),
            'password' => $this->decrypt((string) ($smtp['password'] ?? '')),
            'encryption' => (string) ($smtp['encryption'] ?? 'tls'),
            'from_address' => (string) ($smtp['from_address'] ?? ''),
            'from_name' => (string) ($smtp['from_name'] ?? ''),
        ];
    }

    public function hasSmtp(): bool
    {
        return $this->smtp()['host'] !== '';
    }

    public function hasStoredPassword(): bool
    {
        return ($this->data['smtp']['password'] ?? '') !== '';
    }

    /**
     * Guarda los ajustes. Contraseña vacía = conservar la actual.
     *
     * @param  array<string, bool>  $events
     * @param  array{host?: string, port?: int|string, username?: string, password?: string|null, encryption?: string, from_address?: string, from_name?: string}  $smtp
     */
    public static function save(Clinic $clinic, bool $enabled, array $events, array $smtp): void
    {
        $current = self::for($clinic)->data;
        $password = $current['smtp']['password'] ?? '';

        if (filled($smtp['password'] ?? null)) {
            $password = Crypt::encryptString((string) $smtp['password']);
        }

        $encryption = (string) ($smtp['encryption'] ?? 'tls');
        if (! in_array($encryption, ['tls', 'ssl', 'none'], true)) {
            $encryption = 'tls';
        }

        $settings = is_array($clinic->settings) ? $clinic->settings : [];
        $settings['notifications'] = [
            'enabled' => $enabled,
            'events' => collect(NotificationEvent::cases())
                ->mapWithKeys(fn (NotificationEvent $e) => [$e->value => (bool) ($events[$e->value] ?? true)])
                ->all(),
            'smtp' => [
                'host' => trim((string) ($smtp['host'] ?? '')),
                'port' => (int) ($smtp['port'] ?? 587),
                'username' => trim((string) ($smtp['username'] ?? '')),
                'password' => $password,
                'encryption' => $encryption,
                'from_address' => trim((string) ($smtp['from_address'] ?? '')),
                'from_name' => trim((string) ($smtp['from_name'] ?? '')),
            ],
        ];

        $clinic->forceFill(['settings' => $settings])->save();
    }

    private function decrypt(string $value): string
    {
        if ($value === '') {
            return '';
        }

        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            return '';
        }
    }
}

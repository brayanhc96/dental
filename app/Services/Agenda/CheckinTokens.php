<?php

namespace App\Services\Agenda;

use App\Models\Appointment;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Carbon\CarbonImmutable;

/**
 * Códigos QR de llegada (réplica DentalPin `agenda/checkin.py`): un token firmado, de un solo uso
 * (propósito `checkin`) y corta vida (15 min) que lleva solo ids opacos; la cita sigue siendo la
 * autoridad. Va en el path de la URL (nunca en la query) para que proxies y Referer no lo vean.
 *
 * Formato: base64url(json) . "." . base64url(hmac-sha256). Compacto para que el QR sea legible.
 */
final class CheckinTokens
{
    public const PURPOSE = 'checkin';

    /**
     * @return array{token: string, expires_at: CarbonImmutable, url: string}
     */
    public function mint(Appointment $appointment): array
    {
        $expiresAt = CarbonImmutable::now()->addMinutes((int) config('agenda.checkin_ttl_minutes', 15));
        $payload = $this->encode((string) json_encode([
            't' => self::PURPOSE,
            'a' => (int) $appointment->id,
            'c' => (int) $appointment->clinic_id,
            'e' => $expiresAt->getTimestamp(),
        ]));
        $token = $payload.'.'.$this->sign($payload);

        return ['token' => $token, 'expires_at' => $expiresAt, 'url' => $this->url($token)];
    }

    /**
     * Devuelve [appointment_id, clinic_id] o null si el código es inválido, ajeno o caducó.
     *
     * @return array{0: int, 1: int}|null
     */
    public function verify(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            return null;
        }

        if (! hash_equals($this->sign($parts[0]), $parts[1])) {
            return null;
        }

        $data = json_decode((string) $this->decode($parts[0]), true);
        if (! is_array($data) || ($data['t'] ?? null) !== self::PURPOSE) {
            return null;
        }

        if (! is_int($data['a'] ?? null) || ! is_int($data['c'] ?? null) || ! is_int($data['e'] ?? null)) {
            return null;
        }

        if ($data['e'] < CarbonImmutable::now()->getTimestamp()) {
            return null;
        }

        return [$data['a'], $data['c']];
    }

    /** URL pública del paciente, construida en el servidor desde APP_URL (enlace y QR nunca difieren). */
    public function url(string $token): string
    {
        return rtrim((string) config('app.url'), '/').route('agenda.checkin.public', ['token' => $token], false);
    }

    /** Dibuja la URL como QR en SVG (corrección de errores M, sin GD ni Imagick). */
    public function qrSvg(string $url, int $size = 256): string
    {
        $renderer = new ImageRenderer(new RendererStyle($size, 4), new SvgImageBackEnd);

        $svg = (new Writer($renderer))->writeString($url, 'ISO-8859-1', ErrorCorrectionLevel::M());

        // Sin prólogo XML: el SVG se incrusta en HTML.
        return (string) preg_replace('/^<\?xml[^>]*\?>\s*/', '', $svg);
    }

    private function sign(string $payload): string
    {
        return $this->encode(hash_hmac('sha256', self::PURPOSE.'|'.$payload, $this->secret(), true));
    }

    private function secret(): string
    {
        $secret = config('agenda.checkin_secret');

        return is_string($secret) && $secret !== '' ? $secret : 'agenda-checkin|'.config('app.key');
    }

    private function encode(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private function decode(string $value): string|false
    {
        return base64_decode(strtr($value, '-_', '+/'), true);
    }
}

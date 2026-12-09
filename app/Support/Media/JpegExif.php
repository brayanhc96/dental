<?php

namespace App\Support\Media;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * Lector mínimo de EXIF para JPEG (fecha de captura y orientación) sin depender de la
 * extensión `exif` de PHP, que no siempre está activa (en Laragon local no lo está).
 * Si falla por cualquier motivo devuelve null: la fecha se deja vacía y la foto no se gira.
 */
final class JpegExif
{
    private const TAG_ORIENTATION = 0x0112;

    private const TAG_DATETIME = 0x0132;

    private const TAG_EXIF_IFD = 0x8769;

    private const TAG_DATETIME_ORIGINAL = 0x9003;

    private const TAG_DATETIME_DIGITIZED = 0x9004;

    /** @var array<int, string|int> */
    private array $tags = [];

    private function __construct(string $tiff)
    {
        $this->parseTiff($tiff);
    }

    public static function fromBytes(string $bytes): ?self
    {
        try {
            $tiff = self::extractTiff($bytes);

            return $tiff === null ? null : new self($tiff);
        } catch (Throwable) {
            return null;
        }
    }

    /** Fecha de captura: DateTimeOriginal, luego DateTime y DateTimeDigitized (mismo orden que la referencia). */
    public function capturedAt(): ?CarbonImmutable
    {
        foreach ([self::TAG_DATETIME_ORIGINAL, self::TAG_DATETIME, self::TAG_DATETIME_DIGITIZED] as $tag) {
            $raw = $this->tags[$tag] ?? null;
            if (! is_string($raw)) {
                continue;
            }
            $raw = trim($raw, "\0 ");
            if (preg_match('/^(\d{4}):(\d{2}):(\d{2}) (\d{2}):(\d{2}):(\d{2})$/', $raw, $m) !== 1 || $m[1] === '0000') {
                continue;
            }
            // Fecha imposible (mes 13, día 40, 25:00…): se descarta en vez de «desbordar» a otro día.
            if (! checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || (int) $m[4] > 23 || (int) $m[5] > 59 || (int) $m[6] > 59) {
                continue;
            }
            try {
                return CarbonImmutable::create((int) $m[1], (int) $m[2], (int) $m[3], (int) $m[4], (int) $m[5], (int) $m[6], config('app.timezone'));
            } catch (Throwable) {
                continue;
            }
        }

        return null;
    }

    /** Orientación EXIF (1 = normal; 3, 6 y 8 = girada). */
    public function orientation(): int
    {
        $value = $this->tags[self::TAG_ORIENTATION] ?? 1;

        return is_int($value) && $value >= 1 && $value <= 8 ? $value : 1;
    }

    private static function extractTiff(string $bytes): ?string
    {
        if (strlen($bytes) < 4 || substr($bytes, 0, 2) !== "\xFF\xD8") {
            return null;
        }

        $pos = 2;
        $length = strlen($bytes);
        while ($pos + 4 <= $length) {
            if ($bytes[$pos] !== "\xFF") {
                return null;
            }
            $marker = ord($bytes[$pos + 1]);
            if ($marker === 0xDA || $marker === 0xD9) {
                return null; // empieza la imagen: ya no hay cabeceras
            }
            $segmentLength = unpack('n', substr($bytes, $pos + 2, 2))[1];
            if ($marker === 0xE1 && substr($bytes, $pos + 4, 6) === "Exif\0\0") {
                return substr($bytes, $pos + 10, $segmentLength - 8);
            }
            $pos += 2 + $segmentLength;
        }

        return null;
    }

    private function parseTiff(string $tiff): void
    {
        $order = substr($tiff, 0, 2);
        if ($order !== 'II' && $order !== 'MM') {
            return;
        }
        $little = $order === 'II';
        $ifd0 = $this->u32($tiff, 4, $little);
        $exifIfd = $this->readIfd($tiff, $ifd0, $little);
        if ($exifIfd !== null) {
            $this->readIfd($tiff, $exifIfd, $little);
        }
    }

    /** Lee una IFD; devuelve el puntero a la sub-IFD Exif si lo encuentra. */
    private function readIfd(string $tiff, int $offset, bool $little): ?int
    {
        if ($offset <= 0 || $offset + 2 > strlen($tiff)) {
            return null;
        }
        $count = $this->u16($tiff, $offset, $little);
        $exifPointer = null;

        for ($i = 0; $i < $count; $i++) {
            $entry = $offset + 2 + ($i * 12);
            if ($entry + 12 > strlen($tiff)) {
                break;
            }
            $tag = $this->u16($tiff, $entry, $little);
            $type = $this->u16($tiff, $entry + 2, $little);
            $components = $this->u32($tiff, $entry + 4, $little);

            if ($tag === self::TAG_EXIF_IFD) {
                $exifPointer = $this->u32($tiff, $entry + 8, $little);
            } elseif ($tag === self::TAG_ORIENTATION && $type === 3) {
                $this->tags[$tag] = $this->u16($tiff, $entry + 8, $little);
            } elseif (in_array($tag, [self::TAG_DATETIME, self::TAG_DATETIME_ORIGINAL, self::TAG_DATETIME_DIGITIZED], true) && $type === 2) {
                $valueOffset = $components > 4 ? $this->u32($tiff, $entry + 8, $little) : $entry + 8;
                $this->tags[$tag] = substr($tiff, $valueOffset, $components);
            }
        }

        return $exifPointer;
    }

    private function u16(string $data, int $offset, bool $little): int
    {
        return unpack($little ? 'v' : 'n', substr($data, $offset, 2))[1];
    }

    private function u32(string $data, int $offset, bool $little): int
    {
        return unpack($little ? 'V' : 'N', substr($data, $offset, 4))[1];
    }
}

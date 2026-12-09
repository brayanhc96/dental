<?php

namespace App\Services;

use App\Support\Media\JpegExif;
use GdImage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Miniaturas de fotos y radiografías (réplica DentalPin `media/thumbnails`), con GD:
 * - thumb: lado mayor 256 px, JPEG calidad 80 (tarjetas de la galería).
 * - medium: lado mayor 1024 px, JPEG calidad 85 (visor).
 * El original no se toca. Se guardan junto al archivo: `{ruta}.thumb.jpg` y `{ruta}.medium.jpg`.
 * Si GD no puede abrir la imagen (o es demasiado grande para la memoria) no se crean y la galería
 * usa el original: nunca hace fallar la subida.
 */
class MediaThumbnailService
{
    public const THUMB_EDGE = 256;

    public const MEDIUM_EDGE = 1024;

    public const THUMB_SUFFIX = '.thumb.jpg';

    public const MEDIUM_SUFFIX = '.medium.jpg';

    /** Tope absoluto de píxeles; además se comprueba la memoria libre (ver fitsInMemory). */
    private const MAX_PIXELS = 24_000_000;

    private const THUMBNAILABLE = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp', 'image/gif'];

    public function isThumbnailable(string $mime): bool
    {
        return in_array(strtolower($mime), self::THUMBNAILABLE, true);
    }

    /**
     * @return array{thumb?: string, medium?: string}
     */
    public function generate(string $disk, string $path, string $mime): array
    {
        if (! $this->isThumbnailable($mime) || ! function_exists('imagecreatefromstring')) {
            return [];
        }

        try {
            $bytes = Storage::disk($disk)->get($path);
            if (! is_string($bytes) || $bytes === '') {
                return [];
            }

            $size = @getimagesizefromstring($bytes);
            if ($size === false || ($size[0] * $size[1]) > self::MAX_PIXELS || ! $this->fitsInMemory($size[0] * $size[1])) {
                return [];
            }

            $orientation = JpegExif::fromBytes($bytes)?->orientation() ?? 1;
            $image = @imagecreatefromstring($bytes);
            unset($bytes);
            if (! $image instanceof GdImage) {
                return [];
            }

            $written = [];
            foreach (['thumb' => [self::THUMB_EDGE, 80, self::THUMB_SUFFIX], 'medium' => [self::MEDIUM_EDGE, 85, self::MEDIUM_SUFFIX]] as $variant => [$edge, $quality, $suffix]) {
                $jpeg = $this->render($image, $edge, $quality, $orientation);
                if ($jpeg !== null) {
                    Storage::disk($disk)->put($path.$suffix, $jpeg);
                    $written[$variant] = $path.$suffix;
                }
            }
            unset($image);

            return $written;
        } catch (Throwable $e) {
            Log::warning('media.thumbnail_failed', ['path' => $path, 'error' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * GD guarda ~4-5 bytes por píxel: decodificar una foto de celular de 12 MP pide ~60 MB.
     * Un error de memoria de PHP no se puede capturar, así que si no cabe con holgura se omite
     * la miniatura (la galería usa el original).
     */
    private function fitsInMemory(int $pixels): bool
    {
        $limit = $this->memoryLimitBytes();
        if ($limit <= 0) {
            return true;
        }

        $needed = ($pixels * 5) + (8 * 1024 * 1024); // imagen decodificada + lienzos y JPEG de salida

        return $needed < (($limit - memory_get_usage(true)) * 0.8);
    }

    private function memoryLimitBytes(): int
    {
        $raw = trim((string) ini_get('memory_limit'));
        if ($raw === '' || $raw === '-1') {
            return -1;
        }
        $value = (int) $raw;

        return match (strtolower(substr($raw, -1))) {
            'g' => $value * 1024 ** 3,
            'm' => $value * 1024 ** 2,
            'k' => $value * 1024,
            default => $value,
        };
    }

    private function render(GdImage $source, int $edge, int $quality, int $orientation = 1): ?string
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, $edge / max($width, $height)); // nunca agranda
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($newWidth, $newHeight);
        if (! $canvas instanceof GdImage) {
            return null;
        }
        // Fondo blanco para PNG/WebP con transparencia (JPEG no tiene canal alfa).
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
        // Se gira la copia ya reducida (no el original) para no duplicar en memoria la foto completa.
        $canvas = $this->applyOrientation($canvas, $orientation);

        ob_start();
        imagejpeg($canvas, null, $quality);
        $jpeg = (string) ob_get_clean();
        unset($canvas);

        return $jpeg === '' ? null : $jpeg;
    }

    private function applyOrientation(GdImage $image, int $orientation): GdImage
    {
        $angle = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };
        if ($angle === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);
        if (! $rotated instanceof GdImage) {
            return $image;
        }
        unset($image);

        return $rotated;
    }
}

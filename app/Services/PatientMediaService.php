<?php

namespace App\Services;

use App\Enums\FileCategory;
use App\Models\Patient;
use App\Models\PatientFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Almacenamiento privado de fotos, radiografías y documentos del paciente. */
class PatientMediaService
{
    public const MAX_KILOBYTES = 10240;

    /** @var list<string> */
    public const ALLOWED_MIMES = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'application/pdf',
    ];

    public function store(
        Patient $patient,
        UploadedFile $uploaded,
        FileCategory $category,
        int $uploadedBy,
        ?string $takenOn = null,
        ?array $teeth = null,
        ?string $description = null,
    ): PatientFile {
        $path = $uploaded->store('patients/'.$patient->id.'/files', 'local');
        $mime = (string) $uploaded->getMimeType();
        $thumbnailPath = $this->generateThumbnail($path, $patient->id, $mime);

        return PatientFile::query()->create([
            'patient_id' => $patient->id,
            'category' => $category,
            'disk' => 'local',
            'path' => $path,
            'thumbnail_path' => $thumbnailPath,
            'original_name' => mb_substr((string) $uploaded->getClientOriginalName(), 0, 200),
            'mime' => $mime,
            'size_bytes' => (int) $uploaded->getSize(),
            'taken_on' => $takenOn,
            'teeth' => $teeth,
            'description' => $description,
            'uploaded_by' => $uploadedBy,
        ]);
    }

    public function purgeFromDisk(PatientFile $file): void
    {
        $disk = Storage::disk($file->disk);

        if ($disk->exists($file->path)) {
            $disk->delete($file->path);
        }

        if ($file->thumbnail_path && $disk->exists($file->thumbnail_path)) {
            $disk->delete($file->thumbnail_path);
        }
    }

    private function generateThumbnail(string $sourcePath, int $patientId, string $mime): ?string
    {
        if (! str_starts_with($mime, 'image/') || ! extension_loaded('gd')) {
            return null;
        }

        $disk = Storage::disk('local');

        if (! $disk->exists($sourcePath)) {
            return null;
        }

        $contents = $disk->get($sourcePath);
        if ($contents === null) {
            return null;
        }

        $image = @imagecreatefromstring($contents);
        if ($image === false) {
            return null;
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $max = 360;
        $scale = min(1, $max / max($width, $height, 1));
        $targetW = max(1, (int) round($width * $scale));
        $targetH = max(1, (int) round($height * $scale));

        $thumb = imagecreatetruecolor($targetW, $targetH);
        imagecopyresampled($thumb, $image, 0, 0, 0, 0, $targetW, $targetH, $width, $height);

        ob_start();
        imagejpeg($thumb, null, 82);
        $jpeg = ob_get_clean() ?: '';

        imagedestroy($image);
        imagedestroy($thumb);

        if ($jpeg === '') {
            return null;
        }

        $thumbPath = 'patients/'.$patientId.'/thumbs/'.Str::uuid()->toString().'.jpg';
        $disk->put($thumbPath, $jpeg);

        return $thumbPath;
    }
}

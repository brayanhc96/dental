<?php

namespace App\Services;

use App\Enums\FileCategory;
use App\Enums\MediaCategory;
use App\Enums\MediaDocumentType;
use App\Models\PatientFile;
use App\Support\Media\JpegExif;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Lógica del módulo media (réplica DentalPin `media`): clasificación de fotos y radiografías,
 * miniaturas y fecha EXIF al subir, filtros de galería, edición de datos, pareja antes/después
 * y archivado (borrado lógico: el archivo y su registro se conservan).
 */
class MediaService
{
    public function __construct(
        private readonly MediaThumbnailService $thumbnails,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Valida y normaliza la clasificación (kind, categoría, vista) igual que la referencia:
     * - documento / consentimiento / otro: sin categoría ni vista;
     * - radiografía: categoría siempre `xray`;
     * - foto: categoría obligatoria (no `xray`); vista opcional pero de esa categoría.
     *
     * @return array{media_category: ?string, media_subtype: ?string}
     */
    public function classify(FileCategory $kind, ?string $category, ?string $subtype): array
    {
        $category = filled($category) ? $category : null;
        $subtype = filled($subtype) ? $subtype : null;

        if (! in_array($kind, [FileCategory::Photo, FileCategory::Radiograph], true)) {
            return ['media_category' => null, 'media_subtype' => null];
        }

        if ($kind === FileCategory::Radiograph) {
            if ($category !== null && $category !== MediaCategory::Xray->value) {
                throw ValidationException::withMessages(['mediaCategory' => 'Una radiografía va en la categoría «Radiografía».']);
            }
            $resolved = MediaCategory::Xray;
        } else {
            $resolved = $category === null ? null : MediaCategory::tryFrom($category);
            if ($resolved === null) {
                throw ValidationException::withMessages(['mediaCategory' => 'Elige la categoría de la foto.']);
            }
            if ($resolved === MediaCategory::Xray) {
                throw ValidationException::withMessages(['mediaCategory' => 'Para radiografías elige el tipo «Radiografía».']);
            }
        }

        if ($subtype !== null && ! array_key_exists($subtype, $resolved->subtypes())) {
            throw ValidationException::withMessages(['mediaSubtype' => 'La vista no corresponde a la categoría elegida.']);
        }

        return ['media_category' => $resolved->value, 'media_subtype' => $subtype];
    }

    /**
     * Tras guardar el archivo: título por defecto, fecha de captura desde EXIF si no se indicó
     * y miniaturas para fotos y radiografías.
     */
    public function afterUpload(PatientFile $file): PatientFile
    {
        $changes = [];

        if (blank($file->title)) {
            $changes['title'] = mb_substr((string) pathinfo((string) $file->original_name, PATHINFO_FILENAME), 0, 255) ?: null;
        }

        if ($file->isImage()) {
            if ($file->taken_on === null && in_array(strtolower((string) $file->mime), ['image/jpeg', 'image/jpg'], true)) {
                $captured = JpegExif::fromBytes((string) Storage::disk($file->disk)->get($file->path))?->capturedAt();
                if ($captured !== null && $captured->lessThanOrEqualTo(now())) {
                    $changes['taken_on'] = $captured->toDateString();
                }
            }

            $written = $this->thumbnails->generate($file->disk, $file->path, (string) $file->mime);
            $changes['thumb_path'] = $written['thumb'] ?? null;
            $changes['medium_path'] = $written['medium'] ?? null;
        }

        if ($changes !== []) {
            $file->forceFill($changes)->save();
        }

        return $file;
    }

    /**
     * Galería (fotos y radiografías) con los filtros de la referencia.
     *
     * @param  array{category?: ?string, subtype?: ?string, from?: ?string, to?: ?string, pair?: ?string, tag?: ?string}  $filters
     * @return Builder<PatientFile>
     */
    public function galleryQuery(int $patientId, array $filters = []): Builder
    {
        $query = PatientFile::query()
            ->where('patient_id', $patientId)
            ->whereIn('category', [FileCategory::Photo->value, FileCategory::Radiograph->value]);

        if (filled($filters['category'] ?? null)) {
            $query->where('media_category', $filters['category']);
        }
        if (filled($filters['subtype'] ?? null)) {
            $query->where('media_subtype', $filters['subtype']);
        }
        // Sin fecha de captura se usa la fecha de subida (como en la referencia).
        if (filled($filters['from'] ?? null)) {
            $query->whereRaw('COALESCE(taken_on, DATE(created_at - INTERVAL 5 HOUR)) >= ?', [$filters['from']]);
        }
        if (filled($filters['to'] ?? null)) {
            $query->whereRaw('COALESCE(taken_on, DATE(created_at - INTERVAL 5 HOUR)) <= ?', [$filters['to']]);
        }
        if (($filters['pair'] ?? null) === 'paired') {
            $query->whereNotNull('paired_file_id');
        } elseif (($filters['pair'] ?? null) === 'unpaired') {
            $query->whereNull('paired_file_id');
        }
        if (filled($filters['tag'] ?? null)) {
            $query->whereJsonContains('tags', mb_strtolower(trim((string) $filters['tag'])));
        }

        return $query
            ->orderByRaw('COALESCE(taken_on, DATE(created_at - INTERVAL 5 HOUR)) DESC')
            ->orderByDesc('id');
    }

    /**
     * Documentos administrativos (todo lo que no es foto ni radiografía).
     *
     * @return Builder<PatientFile>
     */
    public function documentsQuery(int $patientId, ?string $documentType = null): Builder
    {
        $query = PatientFile::query()
            ->where('patient_id', $patientId)
            ->whereNotIn('category', [FileCategory::Photo->value, FileCategory::Radiograph->value]);

        if (filled($documentType)) {
            $query->where('document_type', $documentType);
        }

        return $query->orderByDesc('created_at')->orderByDesc('id');
    }

    /**
     * Edita los datos de una foto/radiografía o de un documento.
     *
     * @param  array{title?: ?string, description?: ?string, taken_on?: ?string, teeth?: ?array<int>, tags?: ?array<string>, media_category?: ?string, media_subtype?: ?string, document_type?: ?string}  $data
     */
    public function updateMetadata(PatientFile $file, array $data): PatientFile
    {
        $before = $file->only(['title', 'description', 'taken_on', 'teeth', 'tags', 'media_category', 'media_subtype', 'document_type']);
        $changes = [];

        foreach (['title', 'description'] as $field) {
            if (array_key_exists($field, $data)) {
                $changes[$field] = filled($data[$field]) ? trim((string) $data[$field]) : null;
            }
        }
        if (array_key_exists('taken_on', $data)) {
            $changes['taken_on'] = filled($data['taken_on']) ? $data['taken_on'] : null;
        }
        if (array_key_exists('teeth', $data)) {
            $changes['teeth'] = $data['teeth'] === [] ? null : $data['teeth'];
        }
        if (array_key_exists('tags', $data)) {
            $changes['tags'] = $this->normalizeTags($data['tags'] ?? []);
        }

        if ($file->isGalleryMedia()) {
            if (array_key_exists('media_category', $data) || array_key_exists('media_subtype', $data)) {
                $changes += $this->classify(
                    $file->category,
                    $data['media_category'] ?? $file->media_category?->value,
                    array_key_exists('media_subtype', $data) ? $data['media_subtype'] : $file->media_subtype,
                );
            }
        } elseif (array_key_exists('document_type', $data)) {
            $type = filled($data['document_type']) ? MediaDocumentType::tryFrom((string) $data['document_type']) : null;
            if (filled($data['document_type']) && $type === null) {
                throw ValidationException::withMessages(['documentType' => 'Tipo de documento no válido.']);
            }
            $changes['document_type'] = $type?->value;
            if ($type !== null) {
                $changes['category'] = $type->fileCategory()->value;
            }
        }

        $file->forceFill($changes)->save();
        $this->audit->log('patient_file.updated', $file, $before, $file->only(array_keys($changes)));

        return $file;
    }

    /**
     * Empareja dos fotos/radiografías del mismo paciente como antes/después (bidireccional).
     * Si alguna ya tenía pareja, la anterior queda libre (la referencia dejaba el enlace colgando).
     */
    public function pair(PatientFile $a, PatientFile $b): void
    {
        if ((int) $a->id === (int) $b->id) {
            throw ValidationException::withMessages(['pair' => 'No se puede emparejar una foto consigo misma.']);
        }
        if ((int) $a->patient_id !== (int) $b->patient_id) {
            throw ValidationException::withMessages(['pair' => 'Las dos imágenes deben ser del mismo paciente.']);
        }
        if (! $a->isGalleryMedia() || ! $b->isGalleryMedia() || ! $a->isImage() || ! $b->isImage()) {
            throw ValidationException::withMessages(['pair' => 'Solo se emparejan fotos o radiografías.']);
        }

        DB::transaction(function () use ($a, $b): void {
            // Relee ambas filas bloqueadas: dos emparejamientos a la vez no dejan enlaces cruzados.
            $locked = PatientFile::query()->whereKey([$a->id, $b->id])->lockForUpdate()->get()->keyBy('id');
            $a->paired_file_id = $locked[$a->id]->paired_file_id ?? null;
            $b->paired_file_id = $locked[$b->id]->paired_file_id ?? null;

            $this->releasePartner($a, except: (int) $b->id);
            $this->releasePartner($b, except: (int) $a->id);

            $a->forceFill(['paired_file_id' => $b->id])->save();
            $b->forceFill(['paired_file_id' => $a->id])->save();
        });

        $this->audit->log('patient_file.paired', $a, [], ['paired_file_id' => $b->id, 'patient_id' => $a->patient_id]);
    }

    public function unpair(PatientFile $file): void
    {
        $partnerId = $file->paired_file_id;
        if ($partnerId === null) {
            return;
        }

        DB::transaction(function () use ($file): void {
            $this->releasePartner($file, except: 0);
            $file->forceFill(['paired_file_id' => null])->save();
        });

        $this->audit->log('patient_file.unpaired', $file, ['paired_file_id' => $partnerId], ['paired_file_id' => null]);
    }

    /**
     * Archiva (borrado lógico) un archivo. Se conserva en disco y en la base para la historia
     * clínica; deja de mostrarse en la ficha. Libera su pareja antes/después.
     */
    public function archive(PatientFile $file): void
    {
        DB::transaction(function () use ($file): void {
            if ($file->paired_file_id !== null) {
                $this->releasePartner($file, except: 0);
                $file->forceFill(['paired_file_id' => null])->save();
            }
            $file->delete();
        });

        $this->audit->log('patient_file.archived', $file, [], ['patient_id' => $file->patient_id, 'category' => $file->category->value]);
    }

    /**
     * @param  array<int, string>|string|null  $tags
     * @return list<string>|null
     */
    public function normalizeTags(array|string|null $tags): ?array
    {
        if (is_string($tags)) {
            $tags = explode(',', $tags);
        }
        $clean = [];
        foreach ($tags ?? [] as $tag) {
            $tag = mb_substr(mb_strtolower(trim((string) $tag)), 0, 40);
            if ($tag !== '' && ! in_array($tag, $clean, true)) {
                $clean[] = $tag;
            }
        }

        return $clean === [] ? null : array_slice($clean, 0, 20);
    }

    /** Quita el enlace de vuelta de la pareja actual de $file (si apunta a $file). */
    private function releasePartner(PatientFile $file, int $except): void
    {
        if ($file->paired_file_id === null || (int) $file->paired_file_id === $except) {
            return;
        }

        PatientFile::query()
            ->whereKey($file->paired_file_id)
            ->where('paired_file_id', $file->id)
            ->update(['paired_file_id' => null]);
    }
}

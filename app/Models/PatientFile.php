<?php

namespace App\Models;

use App\Enums\FileCategory;
use App\Enums\MediaCategory;
use App\Enums\MediaDocumentType;
use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property FileCategory $category
 * @property list<int>|null $teeth
 * @property MediaCategory|null $media_category
 * @property MediaDocumentType|null $document_type
 * @property list<string>|null $tags
 */
class PatientFile extends Model
{
    use BelongsToClinic;
    use SoftDeletes;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => FileCategory::class,
            'taken_on' => 'date',
            'teeth' => 'array',
            'size_bytes' => 'integer',
            // Módulo media (2026-12-04)
            'media_category' => MediaCategory::class,
            'document_type' => MediaDocumentType::class,
            'tags' => 'array',
        ];
    }

    /**
     * Pareja antes/después (módulo media, 2026-12-04).
     *
     * @return BelongsTo<PatientFile, $this>
     */
    public function pairedFile(): BelongsTo
    {
        return $this->belongsTo(PatientFile::class, 'paired_file_id');
    }

    /** Foto o radiografía: va a la galería con miniatura y visor. */
    public function isGalleryMedia(): bool
    {
        return in_array($this->category, [FileCategory::Photo, FileCategory::Radiograph], true);
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime, 'image/');
    }

    public function displayTitle(): string
    {
        return filled($this->title) ? (string) $this->title : (string) $this->original_name;
    }

    /**
     * @return BelongsTo<Patient, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}

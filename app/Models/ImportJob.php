<?php

namespace App\Models;

use App\Enums\ImportJobStatus;
use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property ImportJobStatus $status
 * @property list<array{row: int, severity: string, code: string, message: string}>|null $warnings
 * @property list<array<string, string|null>>|null $preview_sample
 */
class ImportJob extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id', 'clinic_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ImportJobStatus::class,
            'warnings' => 'array',
            'preview_sample' => 'array',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

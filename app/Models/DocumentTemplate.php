<?php

namespace App\Models;

use App\Enums\DocumentKind;
use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;

/**
 * @property DocumentKind $kind
 */
class DocumentTemplate extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => DocumentKind::class,
            'version' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}

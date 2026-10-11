<?php

namespace App\Models;

use App\Enums\MessageTemplateCategory;
use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;

/**
 * Plantilla de mensaje editable por la clínica (F1-NOTIF).
 *
 * @property int $id
 * @property int $clinic_id
 * @property string $key
 * @property string $name
 * @property MessageTemplateCategory $category
 * @property string $body
 * @property bool $is_active
 */
class MessageTemplate extends Model
{
    use BelongsToClinic;

    protected $fillable = ['key', 'name', 'category', 'body', 'is_active'];

    protected function casts(): array
    {
        return [
            'category' => MessageTemplateCategory::class,
            'is_active' => 'boolean',
        ];
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $code
 * @property list<string> $abbreviations
 * @property string $marking_type
 * @property string $color_rule
 * @property bool $is_active
 */
class MinsaFinding extends Model
{
    public $incrementing = false;

    protected $primaryKey = 'code';

    protected $keyType = 'string';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'numeral',
        'name',
        'abbreviations',
        'marking_type',
        'color_rule',
        'location',
        'drawing',
        'notes',
        'page',
        'requires_variant',
        'is_custom',
        'is_active',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'abbreviations' => 'array',
            'page' => 'integer',
            'is_custom' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }
}

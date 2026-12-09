<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;

/**
 * Catálogos de chips de ortodoncia por clínica: arcos y procedimientos (uno por clínica).
 *
 * @property list<string> $wires
 * @property list<string> $procedures
 */
class OrthoSettings extends Model
{
    use BelongsToClinic;

    protected $table = 'ortho_settings';

    protected $guarded = ['id', 'clinic_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'wires' => 'array',
            'procedures' => 'array',
        ];
    }
}

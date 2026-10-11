<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property array<string, mixed> $response_body
 * @property Carbon $expires_at
 */
/** Respuesta guardada de una petición idempotente (24 h). Sin clinic_id: el alcance es (scope, key). */
class IdempotencyKey extends Model
{
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'response_body' => 'array',
            'expires_at' => 'datetime',
        ];
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Clave de captación de la clínica (una por clínica). Solo se guarda el SHA-256 y el prefijo.
 * Sin scope global: la API pública la busca antes de saber la clínica.
 */
class LeadIntakeKey extends Model
{
    protected $table = 'leads_intake_keys';

    protected $guarded = ['id'];

    protected $hidden = ['key_hash'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'last_used_at' => 'datetime',
        ];
    }
}

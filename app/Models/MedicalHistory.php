<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property list<string>|null $conditions
 * @property array<string, mixed>|null $ohis
 */
class MedicalHistory extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'has_allergies' => 'boolean',
            'conditions' => 'array',
            'is_pregnant' => 'boolean',
            'takes_anticoagulants' => 'boolean',
            'smoker' => 'boolean',
            'bruxism' => 'boolean',
            'ohis' => 'array',
            // patients_clinical (2026-12-04): contexto médico ampliado.
            'is_lactating' => 'boolean',
            'inr_value' => 'decimal:2',
            'last_inr_date' => 'date',
            'anesthesia_reaction' => 'boolean',
            'normalized_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Patient, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}

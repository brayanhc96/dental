<?php

namespace App\Models;

use App\Enums\DiagnosisType;
use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClinicalNoteDiagnosis extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => DiagnosisType::class,
            'teeth' => 'array',
        ];
    }

    /**
     * @return BelongsTo<ClinicalNote, $this>
     */
    public function note(): BelongsTo
    {
        return $this->belongsTo(ClinicalNote::class, 'clinical_note_id');
    }

    /**
     * @return BelongsTo<Icd10Code, $this>
     */
    public function icd10(): BelongsTo
    {
        return $this->belongsTo(Icd10Code::class, 'icd10_code', 'code');
    }
}

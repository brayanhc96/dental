<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Bitácora inmutable de cada supresión parcial (réplica DentalPin `gdpr_erasure_audit_logs`).
 * Guarda qué campos se vaciaron y por qué categoría; nunca los valores borrados.
 *
 * @property int $id
 * @property ?int $patient_id
 * @property ?int $request_id
 * @property list<string> $erased_categories
 * @property list<string> $retained_categories
 * @property ?array<string, string> $fields_blanked
 * @property ?string $rationale
 * @property Carbon $executed_at
 * @property ?int $executed_by
 */
class ArcoErasureLog extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id', 'clinic_id'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('La bitácora de supresión es inmutable.'));
        static::deleting(fn () => throw new LogicException('La bitácora de supresión es inmutable.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'erased_categories' => 'array',
            'retained_categories' => 'array',
            'fields_blanked' => 'array',
            'executed_at' => 'datetime',
            'patient_id' => 'integer',
            'request_id' => 'integer',
            'rationale' => 'encrypted',
        ];
    }

    /**
     * @return BelongsTo<Patient, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function executor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'executed_by')->withTrashed();
    }
}

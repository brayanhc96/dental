<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Entrada del diario de actividad (réplica DentalPin `activity_journal`).
 * Solo se añade: editar o borrar una fila lanza excepción (append-only por construcción).
 *
 * @property array<string, mixed> $payload
 */
class ActivityJournalEntry extends Model
{
    use BelongsToClinic;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('El diario de actividad no se puede modificar.');
        });

        static::deleting(function (): void {
            throw new LogicException('El diario de actividad no se puede borrar.');
        });
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id')->withoutGlobalScopes();
    }

    /**
     * @return BelongsTo<Patient, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}

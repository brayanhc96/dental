<?php

namespace App\Models;

use App\Enums\AttendanceKind;
use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Marcación de entrada o salida de un miembro del personal (réplica DentalPin `staff_attendance`).
 * Solo se añade: una corrección es una marcación opuesta posterior, nunca editar ni borrar.
 *
 * @property AttendanceKind $kind
 * @property Carbon $at
 */
class AttendanceEvent extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id', 'clinic_id'];

    protected function casts(): array
    {
        return [
            'kind' => AttendanceKind::class,
            'at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Las marcaciones de asistencia no se pueden modificar.');
        });

        static::deleting(function (): void {
            throw new LogicException('Las marcaciones de asistencia no se pueden borrar.');
        });
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}

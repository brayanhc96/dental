<?php

namespace App\Models;

use App\Enums\StaffTaskPriority;
use App\Enums\StaffTaskStatus;
use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Tarea o encargo interno entre miembros del equipo (réplica DentalPin `staff_tasks`).
 * Sin datos sensibles: «llamar al paciente X», «preparar kit de implantes para el sillón 2».
 * Los cambios de estado pasan siempre por StaffTaskService (máquina de estados).
 *
 * @property StaffTaskStatus $status
 * @property StaffTaskPriority $priority
 * @property Carbon|null $due_date
 * @property Carbon|null $completed_at
 */
class StaffTask extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id', 'clinic_id'];

    protected function casts(): array
    {
        return [
            'status' => StaffTaskStatus::class,
            'priority' => StaffTaskPriority::class,
            'due_date' => 'date',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /** Vencida: tiene fecha límite anterior a hoy (Lima) y sigue pendiente. */
    public function isOverdue(string $todayYmd): bool
    {
        if ($this->due_date === null || in_array($this->status, [StaffTaskStatus::Done, StaffTaskStatus::Cancelled], true)) {
            return false;
        }

        return $this->due_date->format('Y-m-d') < $todayYmd;
    }
}

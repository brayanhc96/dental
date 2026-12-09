<?php

namespace App\Services\Staff;

use App\Enums\StaffTaskPriority;
use App\Enums\StaffTaskStatus;
use App\Exceptions\DomainRuleException;
use App\Models\StaffTask;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Tablero de tareas del equipo (réplica DentalPin `staff_tasks`): alta, listado, edición,
 * transiciones de estado controladas y borrado. Todo queda dentro de la clínica (scope del modelo).
 */
final class StaffTaskService
{
    /**
     * Abiertas primero (por fecha límite, sin fecha al final), luego las más nuevas; id desempata.
     *
     * @param  array{status?: string|null, assignee_id?: int|string|null, due_before?: string|null}  $filters
     * @return LengthAwarePaginator<int, StaffTask>
     */
    public function list(array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        $query = StaffTask::query()->with('assignee:id,name');

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['assignee_id'])) {
            $query->where('assignee_id', (int) $filters['assignee_id']);
        }
        if (! empty($filters['due_before'])) {
            $query->whereDate('due_date', '<=', $filters['due_before']);
        }

        return $query
            ->orderByRaw('completed_at IS NOT NULL')
            ->orderByRaw('due_date IS NULL')
            ->orderBy('due_date')
            ->orderByDesc('created_at')
            ->orderBy('id')
            ->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $data  title, details, priority, assignee_id, due_date
     */
    public function create(array $data, ?User $actor): StaffTask
    {
        $validated = $this->validate($data, creating: true);

        return StaffTask::query()->create([
            'title' => trim((string) $validated['title']),
            'details' => $this->nullable($validated['details'] ?? null),
            'priority' => $validated['priority'] ?? StaffTaskPriority::Normal->value,
            'assignee_id' => $validated['assignee_id'] ?? null,
            'due_date' => $validated['due_date'] ?? null,
            'created_by' => $actor?->id,
            'status' => StaffTaskStatus::Open,
        ]);
    }

    /**
     * Edita campos y/o cambia de estado. Solo se tocan las claves presentes en $data.
     * - Tomar una tarea sin responsable la asigna a quien la toma.
     * - Volver a «abierta» la deja libre (sin responsable), salvo que se indique uno.
     * - «Hecha» registra la hora de cierre. Movimientos no permitidos → error.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(StaffTask $task, array $data, ?User $actor): StaffTask
    {
        $validated = $this->validate($data, creating: false);

        // Relee con bloqueo: dos personas moviendo la misma tarea no pueden saltarse la máquina de estados.
        return DB::transaction(function () use ($task, $data, $validated, $actor): StaffTask {
            $locked = StaffTask::query()->lockForUpdate()->findOrFail($task->getKey());
            $this->apply($locked, $data, $validated, $actor);

            return $locked->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $validated
     */
    private function apply(StaffTask $task, array $data, array $validated, ?User $actor): void
    {
        // Validator descarta claves ausentes; respetamos «presente con null» (p. ej. quitar responsable).
        $changes = array_intersect_key($validated, $data);

        if (array_key_exists('title', $changes)) {
            $changes['title'] = trim((string) $changes['title']);
        }
        if (array_key_exists('details', $changes)) {
            $changes['details'] = $this->nullable($changes['details']);
        }

        $newStatus = isset($changes['status']) ? StaffTaskStatus::from((string) $changes['status']) : null;
        if ($newStatus !== null && $newStatus !== $task->status) {
            if (! $task->status->canMoveTo($newStatus)) {
                throw new DomainRuleException(
                    'No se puede pasar de «'.$task->status->label().'» a «'.$newStatus->label().'».',
                    'status',
                    'invalid_transition',
                );
            }
            if ($newStatus === StaffTaskStatus::Claimed && $task->assignee_id === null && ! array_key_exists('assignee_id', $changes)) {
                $changes['assignee_id'] = $actor?->id;
            }
            if ($newStatus === StaffTaskStatus::Open && ! array_key_exists('assignee_id', $changes)) {
                $changes['assignee_id'] = null;
            }
            if ($newStatus === StaffTaskStatus::Done) {
                $changes['completed_at'] = now();
            }
        } else {
            // Mismo estado: no es una transición.
            unset($changes['status']);
        }

        $task->fill($changes)->save();
    }

    public function delete(StaffTask $task): void
    {
        $task->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validate(array $data, bool $creating): array
    {
        $clinicUsers = Rule::exists('users', 'id')->where('clinic_id', auth()->user()->clinic_id ?? 0)->whereNull('deleted_at');

        return Validator::make($data, [
            'title' => [$creating ? 'required' : 'sometimes', 'string', 'min:1', 'max:200', 'regex:/\S/'],
            'details' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'priority' => ['sometimes', Rule::enum(StaffTaskPriority::class)],
            'status' => [$creating ? 'prohibited' : 'sometimes', Rule::enum(StaffTaskStatus::class)],
            'assignee_id' => ['sometimes', 'nullable', 'integer', $clinicUsers],
            'due_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ], [
            'title.required' => 'Escribe la tarea.',
            'title.regex' => 'Escribe la tarea.',
            'title.max' => 'La tarea no puede pasar de 200 caracteres.',
            'details.max' => 'Los detalles no pueden pasar de 5000 caracteres.',
            'assignee_id.exists' => 'Elige un miembro del equipo de esta clínica.',
            'due_date.date_format' => 'Ingresa una fecha válida.',
        ])->validate();
    }

    private function nullable(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : null;

        return $value === '' ? null : $value;
    }
}

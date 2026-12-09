<?php

use App\Enums\StaffTaskPriority;
use App\Enums\StaffTaskStatus;
use App\Models\StaffTask;
use App\Models\User;
use App\Services\Staff\StaffTaskService;
use App\Support\ClinicClock;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    #[Url(as: 'estado')]
    public string $status = '';

    public bool $showForm = false;

    public string $title = '';

    public string $details = '';

    public string $priority = 'normal';

    public string $assignee_id = '';

    public string $due_date = '';

    public ?string $notice = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('staff_tasks.read'), 403);
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function openCreate(): void
    {
        $this->authorizeWrite();
        $this->resetForm();
        $this->showForm = true;
    }

    public function cancelForm(): void
    {
        $this->resetForm();
    }

    public function save(StaffTaskService $tasks): void
    {
        $this->authorizeWrite();
        $tasks->create([
            'title' => $this->title,
            'details' => $this->details,
            'priority' => $this->priority,
            'assignee_id' => $this->assignee_id === '' ? null : (int) $this->assignee_id,
            'due_date' => $this->due_date === '' ? null : $this->due_date,
        ], auth()->user());

        $this->resetForm();
        $this->notice = 'Tarea creada.';
        $this->resetPage();
    }

    public function setStatus(int $id, string $status, StaffTaskService $tasks): void
    {
        $this->authorizeWrite();
        $this->notice = null;
        $this->resetErrorBag();
        $task = StaffTask::query()->findOrFail($id);
        try {
            $tasks->update($task, ['status' => $status], auth()->user());
        } catch (\Illuminate\Validation\ValidationException $e) {
            // Otro miembro pudo cambiarla antes: se informa arriba, no bajo el filtro «Estado».
            $this->addError('task_status', 'No se pudo actualizar la tarea. '.$e->getMessage());
        }
    }

    public function deleteTask(int $id, StaffTaskService $tasks): void
    {
        $this->authorizeWrite();
        $tasks->delete(StaffTask::query()->findOrFail($id));
        $this->notice = 'Tarea eliminada.';
    }

    private function resetForm(): void
    {
        $this->reset(['showForm', 'title', 'details', 'priority', 'assignee_id', 'due_date']);
        $this->resetErrorBag();
    }

    private function authorizeWrite(): void
    {
        abort_unless(auth()->user()?->can('staff_tasks.write'), 403);
    }

    public function with(StaffTaskService $tasks): array
    {
        $tasksPage = $tasks->list(['status' => $this->status], 20);
        // Un filtro puede dejarnos más allá de la última página.
        if ($tasksPage->isEmpty() && $tasksPage->currentPage() > 1) {
            $this->setPage($tasksPage->lastPage());
            $tasksPage = $tasks->list(['status' => $this->status], 20);
        }

        return [
            'tasks' => $tasksPage,
            'statuses' => StaffTaskStatus::cases(),
            'priorities' => StaffTaskPriority::cases(),
            'members' => $this->showForm ? User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']) : collect(),
            'canWrite' => (bool) auth()->user()?->can('staff_tasks.write'),
            'today' => ClinicClock::today()->format('Y-m-d'),
        ];
    }
}; ?>

<div>
    <x-page-header title="Tareas del equipo" subtitle="Encargos internos entre el personal: quién lo toma, para cuándo y en qué estado está.">
        @if ($canWrite)
            <x-slot:actions>
                <button type="button" class="btn-primary" wire:click="openCreate" data-testid="nueva-tarea">Nueva tarea</button>
            </x-slot:actions>
        @endif
    </x-page-header>

    @if ($notice)
        <p class="mb-4 rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink" role="status" data-testid="aviso-tarea">{{ $notice }}</p>
    @endif

    <x-form-error-summary />

    <div class="mb-4 max-w-xs">
        <x-select name="status" label="Estado" wire:model.live="status" placeholder="Todas">
            @foreach ($statuses as $option)
                <option value="{{ $option->value }}">{{ $option->label() }}</option>
            @endforeach
        </x-select>
    </div>

    @if ($canWrite && $showForm)
        <form wire:submit="save" class="card mb-4 grid gap-3 p-4 sm:grid-cols-2" aria-label="Nueva tarea" novalidate>
            <div class="flex flex-wrap items-center justify-between gap-2 sm:col-span-2">
                <p class="text-sm font-semibold text-ink">Nueva tarea</p>
                <button type="button" class="btn-ghost text-sm" wire:click="cancelForm">Cancelar</button>
            </div>
            <div class="sm:col-span-2">
                <x-input name="title" label="Tarea" wire:model="title" maxlength="200" required placeholder="Ej.: llamar a la paciente para confirmar su control" />
            </div>
            <div class="sm:col-span-2">
                <x-textarea name="details" label="Detalles" wire:model="details" maxlength="5000" />
            </div>
            <x-select name="priority" label="Prioridad" wire:model="priority" :placeholder="null">
                @foreach ($priorities as $option)
                    <option value="{{ $option->value }}">{{ $option->label() }}</option>
                @endforeach
            </x-select>
            <x-input name="due_date" label="Fecha límite" type="date" wire:model="due_date" />
            <x-select name="assignee_id" label="Asignada a" wire:model="assignee_id" placeholder="Sin asignar (la toma quien la reclame)">
                @foreach ($members as $member)
                    <option value="{{ $member->id }}">{{ $member->name }}</option>
                @endforeach
            </x-select>
            <div class="sm:col-span-2">
                <button type="submit" class="btn-primary" data-testid="guardar-tarea">Guardar</button>
            </div>
        </form>
    @endif

    <p class="mb-2 text-sm text-mute" data-testid="total-tareas">{{ $tasks->total() }} {{ $tasks->total() === 1 ? 'tarea' : 'tareas' }}</p>

    @if ($tasks->isEmpty())
        <div class="card">
            <x-empty-state icon="ph-list-checks" title="No hay tareas" />
        </div>
    @else
        <div class="card relative overflow-x-auto">
            <table class="w-full min-w-[720px] text-left text-sm">
                <thead class="border-b border-line text-xs uppercase tracking-wide text-mute">
                    <tr>
                        <th class="px-4 py-3 font-medium">Tarea</th>
                        <th class="px-4 py-3 font-medium">Prioridad</th>
                        <th class="px-4 py-3 font-medium">Asignada a</th>
                        <th class="px-4 py-3 font-medium">Fecha límite</th>
                        <th class="px-4 py-3 font-medium">Estado</th>
                        <th class="px-4 py-3 font-medium"><span class="sr-only">Acciones</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($tasks as $task)
                        @php($overdue = $task->isOverdue($today))
                        <tr class="border-b border-line align-top last:border-0" wire:key="task-{{ $task->id }}" data-testid="tarea-{{ $task->id }}">
                            <td class="max-w-md px-4 py-3">
                                <p class="font-medium text-ink">{{ $task->title }}</p>
                                @if ($task->details)
                                    <p class="mt-1 line-clamp-2 text-xs text-mute" title="{{ $task->details }}">{{ $task->details }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3"><x-badge-status :status="$task->priority" /></td>
                            <td class="px-4 py-3 {{ $task->assignee ? 'text-ink' : 'text-mute' }}">{{ $task->assignee?->name ?? '—' }}</td>
                            <td class="px-4 py-3 whitespace-nowrap {{ $overdue ? 'font-semibold text-danger' : '' }}">
                                {{ $task->due_date ? fmt_date($task->due_date) : '—' }}
                                @if ($overdue)<span class="sr-only">(vencida)</span>@endif
                            </td>
                            <td class="px-4 py-3">
                                @if ($canWrite && $task->status->next() !== [])
                                    <label for="estado-{{ $task->id }}" class="sr-only">Estado de la tarea</label>
                                    <select id="estado-{{ $task->id }}" class="field py-1 pr-8 text-xs" data-testid="estado-{{ $task->id }}"
                                            x-on:change="$wire.setStatus({{ $task->id }}, $event.target.value)">
                                        <option value="{{ $task->status->value }}" selected>{{ $task->status->label() }}</option>
                                        @foreach ($task->status->next() as $next)
                                            <option value="{{ $next->value }}">{{ $next->label() }}</option>
                                        @endforeach
                                    </select>
                                @else
                                    <x-badge-status :status="$task->status" />
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                @if ($canWrite)
                                    <button type="button" class="btn-ghost text-xs text-danger" wire:click="deleteTask({{ $task->id }})"
                                            wire:confirm="¿Eliminar esta tarea? No se puede deshacer." aria-label="Eliminar tarea {{ $task->title }}">
                                        <i class="ph-duotone ph-trash" aria-hidden="true"></i> Eliminar
                                    </button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $tasks->links() }}</div>
    @endif
</div>

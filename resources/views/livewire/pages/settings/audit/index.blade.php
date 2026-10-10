<?php

use App\Models\AuditLog;
use App\Models\User;
use App\Support\ClinicClock;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    public string $userId = '';

    public string $action = '';

    public string $from = '';

    public string $to = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('audit.view'), 403);
    }

    public function updatedUserId(): void
    {
        $this->resetPage();
    }

    public function updatedAction(): void
    {
        $this->resetPage();
    }

    public function updatedFrom(): void
    {
        $this->resetPage();
    }

    public function updatedTo(): void
    {
        $this->resetPage();
    }

    public function with(): array
    {
        $rules = [];
        if ($this->from !== '') {
            $rules['from'] = ['date_format:Y-m-d'];
        }
        if ($this->to !== '') {
            $rules['to'] = ['date_format:Y-m-d'];
        }
        if ($rules !== []) {
            $this->validate($rules);
        }

        $needle = str_replace(['%', '_'], ['\%', '\_'], $this->action);

        return [
            'logs' => AuditLog::query()
                ->with('user')
                ->when($this->userId !== '', fn ($query) => $query->where('user_id', $this->userId))
                ->when($needle !== '', fn ($query) => $query->where('action', 'like', '%'.$needle.'%'))
                ->when($this->from !== '', fn ($query) => $query->where('created_at', '>=', ClinicClock::fromLocal($this->from, '00:00')))
                ->when($this->to !== '', fn ($query) => $query->where('created_at', '<', ClinicClock::fromLocal($this->to, '00:00')->addDay()))
                ->orderByDesc('id')
                ->paginate(50),
            'people' => User::query()->orderBy('name')->get(['id', 'name']),
        ];
    }
}; ?>

<div>
    <x-page-header title="Auditoría" subtitle="Hora de Lima. Lo guardado en la base sigue en UTC." />

    <form class="mb-4 grid gap-3 sm:grid-cols-4">
        <x-select name="userId" label="Usuario" wire:model.live="userId">
            @foreach ($people as $person)
                <option value="{{ $person->id }}">{{ $person->name }}</option>
            @endforeach
        </x-select>
        <x-input name="action" label="Acción" wire:model.live="action" placeholder="auth.login" />
        <x-input name="from" label="Desde" type="date" wire:model.live="from" />
        <x-input name="to" label="Hasta" type="date" wire:model.live="to" />
    </form>

    @if ($logs->isEmpty())
        <div class="card">
            <x-empty-state icon="ph-scroll" title="No hay registros con ese filtro" />
        </div>
    @else
        <div class="card overflow-x-auto">
            <table class="w-full min-w-[720px] text-left text-sm">
                <thead class="border-b border-line text-xs uppercase tracking-wide text-mute">
                    <tr>
                        <th class="px-4 py-3 font-medium">Cuándo</th>
                        <th class="px-4 py-3 font-medium">Usuario</th>
                        <th class="px-4 py-3 font-medium">Acción</th>
                        <th class="px-4 py-3 font-medium">IP</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($logs as $log)
                        <tr class="border-b border-line last:border-0">
                            <td class="px-4 py-3 whitespace-nowrap">{{ fmt_datetime($log->created_at) }}</td>
                            <td class="px-4 py-3">{{ $log->user?->name ?? 'Sistema' }}</td>
                            <td class="px-4 py-3 font-mono text-xs">{{ $log->action }}</td>
                            <td class="px-4 py-3 text-mute">{{ $log->ip }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $logs->links() }}</div>
    @endif
</div>

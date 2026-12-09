<?php

use App\Models\PatientSegment;
use App\Services\PatientSegmentsService;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    public bool $showForm = false;

    public ?int $editingId = null;

  /** @var array<string, string|null> */
    public array $form = [
        'name' => '',
        'color' => '',
        'description' => '',
    ];

    public ?int $viewMembersId = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can(PatientSegmentsService::READ), 403);
    }

    private function canWrite(): bool
    {
        return (bool) auth()->user()?->can(PatientSegmentsService::WRITE);
    }

    public function openCreate(): void
    {
        abort_unless($this->canWrite(), 403);
        $this->editingId = null;
        $this->form = ['name' => '', 'color' => '', 'description' => ''];
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function startEdit(int $id): void
    {
        abort_unless($this->canWrite(), 403);
        $segment = PatientSegment::query()->findOrFail($id);
        $this->editingId = $segment->id;
        $this->form = [
            'name' => $segment->name,
            'color' => $segment->color ?? '',
            'description' => $segment->description ?? '',
        ];
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function save(PatientSegmentsService $svc): void
    {
        abort_unless($this->canWrite(), 403);
        $payload = [
            'name' => trim($this->form['name']),
            'color' => $this->form['color'] === '' ? null : $this->form['color'],
            'description' => $this->form['description'] === '' ? null : $this->form['description'],
        ];

        if ($this->editingId === null) {
            $svc->create($payload);
        } else {
            $segment = PatientSegment::query()->findOrFail($this->editingId);
            $svc->update($segment, $payload);
        }

        $this->showForm = false;
        $this->editingId = null;
    }

    public function delete(int $id, PatientSegmentsService $svc): void
    {
        abort_unless($this->canWrite(), 403);
        $segment = PatientSegment::query()->findOrFail($id);
        $svc->delete($segment);
        if ($this->viewMembersId === $id) {
            $this->viewMembersId = null;
        }
    }

    public function toggleMembers(int $id): void
    {
        $this->viewMembersId = $this->viewMembersId === $id ? null : $id;
    }

    public function with(PatientSegmentsService $svc): array
    {
        $segments = $svc->listWithMemberCounts();
        $members = collect();
        if ($this->viewMembersId !== null) {
            $segment = $segments->firstWhere('id', $this->viewMembersId);
            if ($segment !== null) {
                $members = $svc->members($segment);
            }
        }

        return [
            'segments' => $segments,
            'members' => $members,
            'canWrite' => $this->canWrite(),
        ];
    }
}; ?>

<div>
    <x-page-header title="Grupos de pacientes" subtitle="Etiquetas para campañas y segmentación.">
        <x-slot:actions>
            @if ($canWrite)
                <button type="button" wire:click="openCreate" class="btn-primary">Nuevo grupo</button>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if ($showForm)
        <form wire:submit="save" class="card mb-4 space-y-3 p-5">
            <h2 class="text-sm font-semibold uppercase tracking-wide text-mute">{{ $editingId ? 'Editar grupo' : 'Nuevo grupo' }}</h2>
            <x-input name="form.name" label="Nombre" wire:model="form.name" maxlength="60" required />
            <x-input name="form.color" label="Color (#RRGGBB)" wire:model="form.color" placeholder="#2563eb" maxlength="7" />
            <label class="block text-sm">
                <span class="mb-1 block text-mute">Descripción</span>
                <textarea wire:model="form.description" rows="2" class="w-full rounded-lg border border-line bg-surface px-3 py-2 text-sm text-ink"></textarea>
            </label>
            <div class="flex flex-wrap gap-2">
                <button type="submit" class="btn-primary">Guardar</button>
                <button type="button" wire:click="$set('showForm', false)" class="btn-outline">Cancelar</button>
            </div>
        </form>
    @endif

    @if ($segments->isEmpty())
        <div class="card"><x-empty-state icon="ph-tag" title="Sin grupos">Crea el primero para asignar pacientes desde su ficha.</x-empty-state></div>
    @else
        <div class="card overflow-x-auto">
            <table class="w-full min-w-[640px] text-left text-sm">
                <thead class="border-b border-line text-xs uppercase tracking-wide text-mute">
                    <tr>
                        <th class="px-4 py-3 font-medium">Grupo</th>
                        <th class="px-4 py-3 font-medium">Pacientes</th>
                        <th class="px-4 py-3 font-medium">Descripción</th>
                        <th class="px-4 py-3 font-medium"></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($segments as $segment)
                        <tr wire:key="seg-{{ $segment->id }}" class="border-b border-line last:border-0">
                            <td class="px-4 py-3">
                                <span class="inline-flex items-center gap-2 rounded-full px-2 py-0.5 text-xs font-medium text-ink"
                                    @if ($segment->color) style="background-color: {{ $segment->color }}; color: #fff" @endif>
                                    {{ $segment->name }}
                                </span>
                            </td>
                            <td class="px-4 py-3 tabular-nums text-ink">{{ $segment->member_count ?? $segment->links_count ?? 0 }}</td>
                            <td class="max-w-xs truncate px-4 py-3 text-mute">{{ $segment->description ?: '—' }}</td>
                            <td class="px-4 py-3 text-right">
                                <button type="button" wire:click="toggleMembers({{ $segment->id }})" class="btn-outline text-xs">Ver miembros</button>
                                @if ($canWrite)
                                    <button type="button" wire:click="startEdit({{ $segment->id }})" class="btn-outline text-xs">Editar</button>
                                    <button type="button" wire:click="delete({{ $segment->id }})" wire:confirm="¿Eliminar este grupo? Se quitará a todos los pacientes del grupo." class="btn-outline text-xs text-danger">Eliminar</button>
                                @endif
                            </td>
                        </tr>
                        @if ($viewMembersId === $segment->id)
                            <tr wire:key="seg-members-{{ $segment->id }}" class="bg-surface-2">
                                <td colspan="4" class="px-4 py-3">
                                    @if ($members->isEmpty())
                                        <p class="text-sm text-mute">Nadie en este grupo todavía.</p>
                                    @else
                                        <ul class="list-disc space-y-1 pl-5 text-sm text-ink">
                                            @foreach ($members as $member)
                                                <li wire:key="mem-{{ $member->id }}">
                                                    <a href="{{ route('patients.show', $member) }}" wire:navigate class="text-accent hover:underline">{{ $member->full_name }}</a>
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </td>
                            </tr>
                        @endif
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
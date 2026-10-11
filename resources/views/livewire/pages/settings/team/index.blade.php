<?php

use App\Enums\UserRole;
use App\Models\User;
use App\Services\TrustedDevices;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    public function mount(): void
    {
        abort_unless(auth()->user()?->can('users.manage'), 403);
    }

    public function revokeTrustedDevices(TrustedDevices $devices): void
    {
        abort_unless(auth()->user()?->can('users.manage'), 403);

        $clinicId = (int) auth()->user()->clinic_id;
        $devices->revokeAllForClinic($clinicId);

        session()->flash('status', 'Se revocó el acceso por PIN en todas las PCs habilitadas de esta clínica.');
    }

    public function with(): array
    {
        return [
            'users' => User::query()->with('roles')->orderBy('name')->get(),
        ];
    }
}; ?>

<div>
    <x-page-header title="Equipo" subtitle="Quien entra al consultorio y qué puede hacer.">
        <x-slot:actions>
            <button type="button" wire:click="revokeTrustedDevices" wire:confirm="¿Revocar el acceso por PIN en todas las PCs de esta clínica?" class="btn-outline">Revocar PCs</button>
            <a href="{{ route('settings.team.create') }}" wire:navigate class="btn-primary">Nuevo usuario</a>
        </x-slot:actions>
    </x-page-header>

    @if ($users->isEmpty())
        <div class="card">
            <x-empty-state icon="ph-users" title="Todavía no hay usuarios" />
        </div>
    @else
        <div class="card overflow-x-auto">
            <table class="w-full min-w-[640px] text-left text-sm">
                <thead class="border-b border-line text-xs uppercase tracking-wide text-mute">
                    <tr>
                        <th class="px-4 py-3 font-medium">Nombre</th>
                        <th class="px-4 py-3 font-medium">Rol</th>
                        <th class="px-4 py-3 font-medium">Color</th>
                        <th class="px-4 py-3 font-medium">Estado</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($users as $member)
                        @php($role = UserRole::tryFrom((string) $member->roles->first()?->name))
                        <tr class="border-b border-line last:border-0">
                            <td class="px-4 py-3">
                                <a href="{{ route('settings.team.edit', $member) }}" wire:navigate class="font-medium text-ink hover:underline">{{ $member->name }}</a>
                                <p class="text-xs text-mute">{{ $member->email }}</p>
                            </td>
                            <td class="px-4 py-3">{{ $role?->label() ?? '—' }}</td>
                            <td class="px-4 py-3">
                                @if ($member->agenda_color)
                                    <span class="inline-block size-4 rounded-full" style="background: {{ $member->agenda_color }}" title="{{ $member->agenda_color }}"></span>
                                @endif
                            </td>
                            <td class="px-4 py-3">{{ $member->is_active ? 'Activo' : 'Inactivo' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

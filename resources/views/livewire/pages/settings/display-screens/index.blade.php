<?php

use App\Models\DisplayScreen;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    public function delete(int $id): void
    {
        $this->authorize('display_screens.manage');
        DisplayScreen::query()->whereKey($id)->delete();
        $this->dispatch('toast', message: 'Pantalla eliminada.', type: 'ok');
    }

    public function with(): array
    {
        return [
            'screens' => DisplayScreen::query()->withCount('rooms')->orderBy('name')->get(),
        ];
    }
}; ?>

<div>
    <x-page-header title="Sala de espera (TV)" subtitle="Configuración de pantallas, multimedia y tokens de acceso.">
        <x-slot:actions>
            <a href="{{ route('settings.display-screens.create') }}" wire:navigate class="btn-primary">Nueva pantalla</a>
        </x-slot:actions>
    </x-page-header>

    <div class="card overflow-hidden">
        <table class="w-full text-sm">
            <thead class="bg-surface text-muted text-xs uppercase">
                <tr>
                    <th class="px-4 py-2 text-left">Nombre</th>
                    <th class="px-4 py-2 text-left">Código URL</th>
                    <th class="px-4 py-2 text-left">Consultorios</th>
                    <th class="px-4 py-2 text-left">Estado</th>
                    <th class="px-4 py-2"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($screens as $screen)
                    <tr wire:key="scr-{{ $screen->id }}" class="border-t border-line/50">
                        <td class="px-4 py-3 font-medium">{{ $screen->name }}</td>
                        <td class="px-4 py-3 font-mono text-xs">{{ $screen->code }}</td>
                        <td class="px-4 py-3">{{ $screen->rooms_count }}</td>
                        <td class="px-4 py-3">{{ $screen->is_active ? 'Activa' : 'Inactiva' }}</td>
                        <td class="px-4 py-3 text-right space-x-2">
                            <a href="{{ route('settings.display-screens.edit', $screen) }}" wire:navigate class="text-accent font-medium">Editar</a>
                            <button type="button" class="text-danger text-sm" wire:click="delete({{ $screen->id }})" wire:confirm="¿Eliminar esta pantalla?">Eliminar</button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-8 text-center text-muted">No hay pantallas configuradas.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

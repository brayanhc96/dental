<?php

use App\Models\PrescriptionTemplate;
use App\Services\PrescriptionService;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

/*
 * Plantillas de receta de la clínica (DentalPin `prescription_templates`): se crean desde el borrador
 * de una receta («Guardar como plantilla»); aquí se revisan, renombran y eliminan.
 */
new #[Layout('layouts.app')] class extends Component
{
    public ?int $renamingId = null;

    public string $newName = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('prescriptions.write'), 403);
    }

    public function startRename(int $id): void
    {
        $this->authorizeWrite();
        $this->renamingId = PrescriptionTemplate::query()->findOrFail($id)->id;
        $this->newName = (string) PrescriptionTemplate::query()->whereKey($id)->value('name');
        $this->resetErrorBag();
    }

    public function cancelRename(): void
    {
        $this->renamingId = null;
        $this->newName = '';
        $this->resetErrorBag();
    }

    public function rename(PrescriptionService $service): void
    {
        $this->authorizeWrite();

        if ($this->renamingId === null) {
            return;
        }

        try {
            $service->renameTemplate(PrescriptionTemplate::query()->findOrFail($this->renamingId), $this->newName);
        } catch (ValidationException $e) {
            $this->setErrorBag(['newName' => $e->errors()['template_name'] ?? collect($e->errors())->flatten()->all()]);

            return;
        }

        $this->cancelRename();
        session()->flash('status', 'Plantilla renombrada.');
    }

    public function delete(int $id, PrescriptionService $service): void
    {
        $this->authorizeWrite();
        $template = PrescriptionTemplate::query()->findOrFail($id);
        $service->deleteTemplate($template);
        session()->flash('status', 'Plantilla «'.$template->name.'» eliminada.');
    }

    private function authorizeWrite(): void
    {
        abort_unless(auth()->user()?->can('prescriptions.write'), 403);
    }

    public function with(): array
    {
        return [
            'templates' => app(PrescriptionService::class)->templates(),
        ];
    }
}; ?>

<div>
    <x-page-header title="Plantillas de receta" subtitle="Combinaciones favoritas de medicamentos para llenar un borrador de receta en un clic." :back="route('settings.index')" />

    @if (session('status'))
        <p class="mb-4 rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif

    @if ($templates->isEmpty())
        <div class="card mb-4">
            <x-empty-state icon="ph-prescription" title="Aún no hay plantillas">
                Guarda una desde el borrador de una receta con «Guardar como plantilla».
            </x-empty-state>
        </div>
    @else
        <ul class="grid gap-3" aria-label="Plantillas de receta">
            @foreach ($templates as $template)
                <li wire:key="tpl-{{ $template->id }}" class="card p-4" data-testid="plantilla-{{ $template->id }}">
                    @if ($renamingId === $template->id)
                        <form wire:submit="rename" class="grid gap-2 sm:grid-cols-[1fr_auto_auto] sm:items-end" novalidate>
                            <x-input name="newName" label="Nuevo nombre" wire:model="newName" />
                            <button type="submit" class="btn-primary">Guardar</button>
                            <button type="button" class="btn-ghost" wire:click="cancelRename">Cancelar</button>
                        </form>
                    @else
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="font-semibold text-ink">{{ $template->name }}</p>
                            <div class="flex gap-2">
                                <button type="button" class="btn-ghost text-sm" wire:click="startRename({{ $template->id }})">Renombrar</button>
                                <button type="button" class="btn-ghost text-sm text-danger" wire:click="delete({{ $template->id }})"
                                        wire:confirm="¿Eliminar la plantilla «{{ $template->name }}»? Las recetas ya hechas no cambian.">Eliminar</button>
                            </div>
                        </div>
                    @endif
                    <ul class="mt-2 grid gap-0.5 text-sm text-ink-2">
                        @foreach ($template->items as $line)
                            <li>
                                {{ $line['medication_name'] ?? '' }}@if (filled($line['dosage'] ?? null) || filled($line['unit'] ?? null)) — {{ trim(($line['dosage'] ?? '').' '.($line['unit'] ?? '')) }}@endif @if (filled($line['frequency'] ?? null)), {{ $line['frequency'] }}@endif @if (filled($line['duration'] ?? null)) × {{ $line['duration'] }}@endif
                            </li>
                        @endforeach
                    </ul>
                </li>
            @endforeach
        </ul>
    @endif
</div>

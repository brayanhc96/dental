<?php

use App\Enums\ExternalContactType;
use App\Exceptions\DomainRuleException;
use App\Models\ExternalContact;
use App\Services\ExternalContactService;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    public string $name = '';

    public string $phone = '';

    public string $email = '';

    public string $address = '';

    public string $notes = '';

    public ?int $editId = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('lab_orders.manage'), 403);
    }

    public function startEdit(int $id): void
    {
        $contact = ExternalContact::query()->findOrFail($id);
        $this->editId = $contact->id;
        $this->name = $contact->name;
        $this->phone = $contact->phone ?? '';
        $this->email = $contact->email ?? '';
        $this->address = $contact->address ?? '';
        $this->notes = $contact->notes ?? '';
    }

    public function resetForm(): void
    {
        $this->editId = null;
        $this->reset(['name', 'phone', 'email', 'address', 'notes']);
        $this->resetErrorBag();
    }

    public function save(ExternalContactService $contacts): void
    {
        try {
            $payload = [
                'name' => $this->name,
                'phone' => $this->phone,
                'email' => $this->email,
                'address' => $this->address,
                'notes' => $this->notes,
                'contact_type' => ExternalContactType::Lab->value,
            ];
            if ($this->editId) {
                $model = ExternalContact::query()->findOrFail($this->editId);
                $contacts->update($model, $payload, auth()->user());
                session()->flash('status', 'Laboratorio actualizado.');
            } else {
                $contacts->create($payload, auth()->user());
                session()->flash('status', 'Laboratorio registrado.');
            }
            $this->resetForm();
        } catch (DomainRuleException $e) {
            $this->addError('form', $e->getMessage());
        }
    }

    public function toggleActive(int $id, ExternalContactService $contacts): void
    {
        $contact = ExternalContact::query()->findOrFail($id);
        $contacts->update($contact, ['is_active' => ! $contact->is_active], auth()->user());
    }

    public function with(): array
    {
        return [
            'contacts' => ExternalContact::query()
                ->where('contact_type', ExternalContactType::Lab)
                ->orderBy('name')
                ->get(),
        ];
    }
}; ?>

<div>
    <x-page-header title="Laboratorios" subtitle="Directorio de laboratorios externos.">
        <x-slot:actions>
            <a href="{{ route('lab-orders.index') }}" wire:navigate class="btn-outline">Órdenes</a>
        </x-slot:actions>
    </x-page-header>

    @if (session('status'))
        <p class="mb-4 rounded-lg border border-line bg-surface px-4 py-2 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif

    <div class="grid gap-4 nav:grid-cols-2">
        <section class="card p-5">
            <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-mute">{{ $editId ? 'Editar laboratorio' : 'Nuevo laboratorio' }}</h2>
            <form wire:submit="save" class="grid gap-3">
                <x-input wire:model="name" name="name" label="Nombre" required />
                <x-input wire:model="phone" name="phone" label="Teléfono" />
                <x-input wire:model="email" name="email" label="Correo" type="email" />
                <x-input wire:model="address" name="address" label="Dirección" />
                <x-textarea wire:model="notes" name="notes" label="Notas" rows="2" />
                <x-input-error :messages="$errors->get('form')" />
                <div class="flex gap-2">
                    <button type="submit" class="btn-primary">{{ $editId ? 'Guardar' : 'Agregar' }}</button>
                    @if ($editId)
                        <button type="button" wire:click="resetForm" class="btn-outline">Cancelar</button>
                    @endif
                </div>
            </form>
        </section>

        <section class="card p-5 nav:col-span-2">
            <table class="w-full min-w-[640px] text-left text-sm">
                <caption class="sr-only">Laboratorios registrados</caption>
                <thead class="text-mute">
                    <tr><th class="pb-2">Nombre</th><th>Teléfono</th><th>Estado</th><th class="text-right">Acciones</th></tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @forelse ($contacts as $contact)
                        <tr wire:key="lab-{{ $contact->id }}">
                            <td class="py-2 font-medium text-ink">{{ $contact->name }}</td>
                            <td class="py-2 text-mute">{{ $contact->phone ?? '—' }}</td>
                            <td class="py-2">{{ $contact->is_active ? 'Activo' : 'Inactivo' }}</td>
                            <td class="py-2 text-right">
                                <button type="button" wire:click="startEdit({{ $contact->id }})" class="btn-ghost text-xs">Editar</button>
                                <button type="button" wire:click="toggleActive({{ $contact->id }})" class="btn-ghost text-xs">{{ $contact->is_active ? 'Desactivar' : 'Activar' }}</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-6 text-center text-mute">Aún no hay laboratorios. Registra el primero.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
    </div>
</div>

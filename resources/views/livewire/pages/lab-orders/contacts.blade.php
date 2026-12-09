<?php

use App\Enums\ContactType;
use App\Models\Contact;
use App\Services\ContactService;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    #[Url(as: 'tipo', history: true)]
    public string $type = '';

    #[Url(as: 'buscar', history: true)]
    public string $search = '';

    #[Url(as: 'inactivos', history: true)]
    public bool $includeInactive = false;

    /** @var array<string, string> */
    public array $form = [];

    public ?int $editingId = null;

    public bool $showForm = false;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('contacts.view'), 403);
        $this->resetForm();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['type', 'search', 'includeInactive'], true)) {
            $this->resetPage();
        }
    }

    private function authorizeManage(): void
    {
        abort_unless(auth()->user()?->can('contacts.manage'), 403);
    }

    private function resetForm(): void
    {
        $this->form = ['name' => '', 'contact_type' => ContactType::Lab->value, 'phone' => '', 'email' => '', 'address' => '', 'notes' => ''];
    }

    public function openCreate(): void
    {
        $this->authorizeManage();
        $this->editingId = null;
        $this->resetForm();
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function startEdit(int $id): void
    {
        $this->authorizeManage();
        $contact = Contact::query()->findOrFail($id);

        $this->editingId = $contact->id;
        $this->form = [
            'name' => $contact->name,
            'contact_type' => $contact->contact_type->value,
            'phone' => (string) $contact->phone,
            'email' => (string) $contact->email,
            'address' => (string) $contact->address,
            'notes' => (string) $contact->notes,
        ];
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function cancelForm(): void
    {
        $this->showForm = false;
        $this->editingId = null;
        $this->resetErrorBag();
        $this->resetForm();
    }

    public function save(ContactService $contacts): void
    {
        $this->authorizeManage();
        $this->resetErrorBag();

        try {
            if ($this->editingId !== null) {
                $contacts->update(Contact::query()->findOrFail($this->editingId), $this->form);
            } else {
                $contacts->create($this->form);
            }
        } catch (ValidationException $e) {
            $this->setErrorBag(collect($e->errors())->mapWithKeys(fn (array $m, string $k) => ['form.'.$k => $m])->all());

            return;
        }

        $message = $this->editingId !== null ? 'Contacto actualizado.' : 'Contacto añadido al directorio.';
        $this->cancelForm();
        session()->flash('status', $message);
    }

    public function toggleActive(int $id, ContactService $contacts): void
    {
        $this->authorizeManage();
        $contact = Contact::query()->findOrFail($id);
        $contacts->setActive($contact, ! $contact->is_active);
        session()->flash('status', $contact->is_active ? 'Contacto reactivado.' : 'Contacto desactivado. Sus órdenes anteriores se conservan.');
    }

    public function with(): array
    {
        $canManage = (bool) auth()->user()?->can('contacts.manage');
        $type = ContactType::tryFrom($this->type);
        $search = trim($this->search);

        $contacts = Contact::query()
            ->when(! $this->includeInactive, fn ($q) => $q->active())
            ->when($type !== null, fn ($q) => $q->where('contact_type', $type->value))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('notes', 'like', $like));
            })
            ->withCount('labOrders')
            ->orderBy('name')
            ->paginate(20);

        return [
            'contacts' => $contacts,
            'types' => ContactType::cases(),
            'canManage' => $canManage,
            'hasFilters' => $this->type !== '' || $search !== '' || $this->includeInactive,
        ];
    }
}; ?>

<div>
    <x-page-header title="Directorio de laboratorios" subtitle="Laboratorios y otros contactos externos a los que el consultorio envía trabajos o compra." :back="auth()->user()?->can('lab_orders.view') ? route('lab-orders.index') : null">
        <x-slot:actions>
            @if ($canManage)
                <button type="button" class="btn-primary" wire:click="openCreate" data-testid="nuevo-contacto">Añadir contacto</button>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if (session('status'))
        <p class="mb-4 rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif

    @if ($canManage && $showForm)
        <form wire:submit="save" class="card mb-4 grid gap-3 p-4 sm:grid-cols-2 nav:grid-cols-4" aria-label="{{ $editingId !== null ? 'Editar contacto' : 'Añadir contacto' }}" novalidate>
            <div class="flex flex-wrap items-center justify-between gap-2 sm:col-span-2 nav:col-span-4">
                <p class="text-sm font-semibold text-ink">{{ $editingId !== null ? 'Editar contacto' : 'Añadir contacto' }}</p>
                <button type="button" class="btn-ghost text-sm" wire:click="cancelForm">Cancelar</button>
            </div>
            <div class="sm:col-span-2">
                <x-input name="form.name" label="Nombre" wire:model="form.name" />
            </div>
            <x-select name="form.contact_type" label="Tipo" wire:model="form.contact_type" :placeholder="null">
                @foreach ($types as $option)
                    <option value="{{ $option->value }}">{{ $option->label() }}</option>
                @endforeach
            </x-select>
            <x-input name="form.phone" label="Teléfono" inputmode="tel" wire:model="form.phone" />
            <div class="sm:col-span-2">
                <x-input name="form.email" label="Correo" type="email" wire:model="form.email" />
            </div>
            <div class="sm:col-span-2">
                <x-input name="form.address" label="Dirección" wire:model="form.address" />
            </div>
            <div class="sm:col-span-2 nav:col-span-3">
                <x-textarea name="form.notes" label="Notas" rows="2" hint="Opcional." wire:model="form.notes" />
            </div>
            <div class="flex flex-col justify-end">
                <button type="submit" class="btn-primary w-full" data-testid="guardar-contacto">{{ $editingId !== null ? 'Guardar cambios' : 'Añadir contacto' }}</button>
            </div>
        </form>
    @endif

    <form class="card mb-4 grid gap-3 p-4 sm:grid-cols-2 nav:grid-cols-4 nav:items-end" role="search" aria-label="Filtrar contactos" novalidate>
        <x-input name="search" label="Buscar" placeholder="Nombre o notas" wire:model.live.debounce.300ms="search" />
        <x-select name="type" label="Tipo" wire:model.live="type" :placeholder="null">
            <option value="">Todos los tipos</option>
            @foreach ($types as $option)
                <option value="{{ $option->value }}">{{ $option->label() }}</option>
            @endforeach
        </x-select>
        <label class="flex items-center gap-2 pb-2 text-sm text-ink">
            <input type="checkbox" wire:model.live="includeInactive" class="size-4 rounded-[4px] border-line-field text-accent focus:ring-accent">
            Mostrar inactivos
        </label>
        <div class="flex items-center pb-1">
            @if ($hasFilters)
                <button type="button" class="btn-ghost text-sm" wire:click="$set('type', ''); $set('search', ''); $set('includeInactive', false)">Limpiar filtros</button>
            @endif
        </div>
    </form>

    @if ($contacts->isEmpty())
        <div class="card mb-4">
            <x-empty-state icon="ph-address-book" title="No hay contactos con estos filtros">
                @if ($canManage)
                    Añade tu primer laboratorio con «Añadir contacto».
                @else
                    Prueba con otros filtros.
                @endif
            </x-empty-state>
        </div>
    @else
        <div class="card mb-4 overflow-x-auto">
            <table class="w-full min-w-[760px] text-left text-sm">
                <caption class="sr-only">Contactos externos</caption>
                <thead class="border-b border-line text-xs uppercase tracking-wide text-mute">
                    <tr>
                        <th scope="col" class="px-4 py-3 font-medium">Nombre</th>
                        <th scope="col" class="px-4 py-3 font-medium">Tipo</th>
                        <th scope="col" class="px-4 py-3 font-medium">Teléfono</th>
                        <th scope="col" class="px-4 py-3 font-medium">Correo</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium">Órdenes</th>
                        <th scope="col" class="px-4 py-3 font-medium">Estado</th>
                        <th scope="col" class="px-4 py-3"><span class="sr-only">Acciones</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($contacts as $contact)
                        <tr class="border-t border-line" wire:key="contact-{{ $contact->id }}">
                            <td class="px-4 py-3">
                                <span class="font-medium text-ink">{{ $contact->name }}</span>
                                @if ($contact->address)
                                    <p class="max-w-xs truncate text-xs text-mute" title="{{ $contact->address }}">{{ $contact->address }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3">{{ $contact->contact_type->label() }}</td>
                            <td class="px-4 py-3 tabular-nums">{{ $contact->phone ?? '—' }}</td>
                            <td class="px-4 py-3">{{ $contact->email ?? '—' }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $contact->lab_orders_count }}</td>
                            <td class="px-4 py-3">
                                @if ($contact->is_active)
                                    <span class="inline-flex items-center rounded-full bg-ok-50 px-2.5 py-0.5 text-xs font-semibold text-ok">Activo</span>
                                @else
                                    <span class="inline-flex items-center rounded-full bg-line px-2.5 py-0.5 text-xs font-semibold text-ink-2">Inactivo</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                @if ($canManage)
                                    <div class="flex flex-wrap justify-end gap-1">
                                        <button type="button" class="btn-ghost text-sm" wire:click="startEdit({{ $contact->id }})">Editar</button>
                                        <button type="button" class="btn-ghost text-sm" wire:click="toggleActive({{ $contact->id }})">{{ $contact->is_active ? 'Desactivar' : 'Reactivar' }}</button>
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mb-4">{{ $contacts->links() }}</div>
    @endif
</div>

<?php

use App\Enums\MessageTemplateCategory;
use App\Models\MessageTemplate;
use App\Services\MessageRenderer;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    public ?int $editingId = null;

    public string $key = '';

    public string $name = '';

    public string $category = 'seguimiento';

    public string $body = '';

    public bool $isActive = true;

    public function mount(MessageRenderer $renderer): void
    {
        abort_unless(auth()->user()?->can('settings.manage'), 403);
        $renderer->ensureDefaults();
    }

    public function edit(int $id): void
    {
        $template = MessageTemplate::query()->findOrFail($id);

        $this->editingId = $template->id;
        $this->key = $template->key;
        $this->name = $template->name;
        $this->category = $template->category->value;
        $this->body = $template->body;
        $this->isActive = $template->is_active;
        $this->resetErrorBag();
    }

    public function newTemplate(): void
    {
        $this->reset(['editingId', 'key', 'name', 'body']);
        $this->category = 'seguimiento';
        $this->isActive = true;
        $this->resetErrorBag();
    }

    public function insertVariable(string $variable): void
    {
        if (in_array($variable, MessageRenderer::VARIABLES, true)) {
            $this->body = trim($this->body.' '.$variable);
        }
    }

    public function save(MessageRenderer $renderer): void
    {
        $clinicId = auth()->user()->clinic_id;

        $validated = $this->validate([
            'key' => [
                $this->editingId === null ? 'required' : 'nullable',
                'regex:/^[a-z0-9_]{3,40}$/',
                Rule::unique('message_templates', 'key')
                    ->where('clinic_id', $clinicId)
                    ->ignore($this->editingId),
            ],
            'name' => ['required', 'string', 'max:80'],
            'category' => ['required', Rule::enum(MessageTemplateCategory::class)],
            'body' => ['required', 'string', 'min:10', 'max:800'],
            'isActive' => ['boolean'],
        ], [
            'key.regex' => 'Use solo minúsculas, números y guion bajo (3 a 40 caracteres).',
            'key.unique' => 'Ya existe una plantilla con ese identificador.',
            'body.min' => 'El mensaje es muy corto.',
        ]);

        $unknown = $renderer->unknownVariables($this->body);
        if ($unknown !== []) {
            $this->addError('body', 'Variables no reconocidas: '.implode(', ', $unknown).'. Use solo las del botón.');

            return;
        }

        $data = [
            'name' => $validated['name'],
            'category' => $validated['category'],
            'body' => $validated['body'],
            'is_active' => $this->isActive,
        ];

        if ($this->editingId === null) {
            $template = MessageTemplate::query()->create($data + ['key' => $validated['key']]);
            $this->editingId = $template->id;
            $this->key = $template->key;
        } else {
            MessageTemplate::query()->findOrFail($this->editingId)->update($data);
        }

        session()->flash('status', 'Mensaje guardado.');
    }

    public function toggle(int $id): void
    {
        $template = MessageTemplate::query()->findOrFail($id);
        $template->update(['is_active' => ! $template->is_active]);

        if ($this->editingId === $id) {
            $this->isActive = $template->is_active;
        }
    }

    public function with(): array
    {
        $sample = [
            'paciente' => 'María',
            'clinica' => \App\Models\Clinic::query()->find(auth()->user()?->clinic_id)?->trade_name ?? 'Su clínica',
            'cuando' => '15/10/2026',
            'servicio' => 'limpieza dental',
            'doctor' => 'Dr. Pérez',
            'enlace' => 'https://ejemplo.pe/reservar',
        ];

        $groups = MessageTemplate::query()->orderBy('category')->orderBy('name')->get()->groupBy(fn (MessageTemplate $t) => $t->category->value);

        return [
            'groups' => $groups,
            'categories' => MessageTemplateCategory::cases(),
            'variables' => MessageRenderer::VARIABLES,
            'preview' => $this->body !== '' ? app(MessageRenderer::class)->render($this->body, $sample) : '',
        ];
    }
}; ?>

<div class="space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-ink">Mensajes</h1>
            <p class="text-sm text-mute">Textos para WhatsApp. Se envían a mano desde el enlace; el sistema no envía nada solo.</p>
        </div>
        <button type="button" wire:click="newTemplate" class="btn-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent">Nuevo mensaje</button>
    </header>

    @if (session('status'))
        <p class="card px-4 py-3 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif

    <div class="grid gap-6 lg:grid-cols-[1fr_1.1fr]">
        <section aria-labelledby="list-title" class="space-y-4">
            <h2 id="list-title" class="text-sm font-semibold uppercase tracking-wide text-mute">Mensajes guardados</h2>

            @forelse ($categories as $category)
                @if (($groups[$category->value] ?? collect())->isNotEmpty())
                    <div class="card overflow-hidden">
                        <h3 class="border-b border-line px-4 py-2 text-xs font-semibold uppercase tracking-wide text-mute">{{ $category->label() }}</h3>
                        <ul class="divide-y divide-line">
                            @foreach ($groups[$category->value] as $template)
                                <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm">
                                    <button type="button" wire:click="edit({{ $template->id }})"
                                        class="text-left font-medium text-ink underline-offset-2 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent">
                                        {{ $template->name }}
                                    </button>
                                    <span class="flex items-center gap-2">
                                        <span class="text-xs {{ $template->is_active ? 'text-ink-2' : 'text-mute' }}">{{ $template->is_active ? 'Activo' : 'Desactivado' }}</span>
                                        <button type="button" wire:click="toggle({{ $template->id }})" class="btn-outline text-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent">
                                            {{ $template->is_active ? 'Desactivar' : 'Activar' }}
                                        </button>
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            @empty
                <x-empty-state icon="ph-chat-text" title="Sin mensajes">Cree el primero con el botón de arriba.</x-empty-state>
            @endforelse
        </section>

        <section aria-labelledby="editor-title" class="card space-y-4 p-5">
            <h2 id="editor-title" class="text-sm font-semibold uppercase tracking-wide text-mute">{{ $editingId ? 'Editar mensaje' : 'Mensaje nuevo' }}</h2>

            <form wire:submit="save" class="space-y-4" novalidate>
                @if ($editingId === null)
                    <x-input name="key" label="Identificador (sin espacios)" wire:model="key" hint="Ejemplo: recordatorio_limpieza" />
                @else
                    <p class="text-xs text-mute">Identificador: <span class="font-mono">{{ $key }}</span></p>
                @endif

                <x-input name="name" label="Nombre" wire:model="name" maxlength="80" />

                <x-select name="category" label="Categoría" wire:model="category" :placeholder="null">
                    @foreach ($categories as $option)
                        <option value="{{ $option->value }}">{{ $option->label() }}</option>
                    @endforeach
                </x-select>

                <div>
                    <label for="message-body" class="field-label">Texto del mensaje</label>
                    <textarea id="message-body" wire:model.live.debounce.300ms="body" rows="5" class="field" aria-describedby="variables-help"></textarea>
                    @error('body')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                    <div id="variables-help" class="mt-2 flex flex-wrap gap-1.5">
                        @foreach ($variables as $variable)
                            <button type="button" wire:click="insertVariable('{{ $variable }}')"
                                class="rounded-full border border-line px-2.5 py-1 text-xs text-ink-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent">{{ $variable }}</button>
                        @endforeach
                    </div>
                </div>

                <label class="flex items-center gap-2 text-sm text-ink">
                    <input type="checkbox" wire:model="isActive" class="size-4 accent-accent"> Disponible para enviar
                </label>

                <div class="rounded-lg border border-dashed border-line bg-canvas p-3 text-sm text-ink-2" aria-live="polite">
                    <p class="mb-1 text-xs uppercase tracking-wide text-mute">Vista previa</p>
                    <p>{{ $preview !== '' ? $preview : 'Escriba el texto para ver cómo quedará.' }}</p>
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="btn-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent">Guardar</button>
                </div>
            </form>
        </section>
    </div>
</div>

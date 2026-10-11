<?php

use App\Enums\DisplayMediaKind;
use App\Models\DisplayMediaItem;
use App\Models\DisplayScreen;
use App\Models\Room;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new #[Layout('layouts.app')] class extends Component
{
    use WithFileUploads;

    public ?DisplayScreen $displayScreen = null;

    public string $name = '';

    public string $code = '';

    public string $footer_text = '';

    public int $poll_interval_seconds = 4;

    public bool $voice_enabled = true;

    public bool $is_active = true;

    /** @var list<int> */
    public array $room_ids = [];

    public ?string $plainToken = null;

    public string $media_title = '';

    public string $media_kind = 'image';

    public string $media_youtube_url = '';

    public $media_file;

    public function mount(?DisplayScreen $displayScreen = null): void
    {
        $this->authorize('display_screens.manage');

        if ($displayScreen?->exists) {
            $this->displayScreen = $displayScreen;
            $this->name = $displayScreen->name;
            $this->code = $displayScreen->code;
            $this->footer_text = (string) $displayScreen->footer_text;
            $this->poll_interval_seconds = (int) $displayScreen->poll_interval_seconds;
            $this->voice_enabled = $displayScreen->voice_enabled;
            $this->is_active = $displayScreen->is_active;
            $this->room_ids = $displayScreen->rooms()->pluck('rooms.id')->all();
        }
    }

    public function save(): void
    {
        $this->authorize('display_screens.manage');
        $clinicId = (int) auth()->user()->clinic_id;

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:80'],
            'code' => [
                'required', 'string', 'max:40', 'alpha_dash',
                Rule::unique('display_screens', 'code')->where('clinic_id', $clinicId)->ignore($this->displayScreen?->id),
            ],
            'footer_text' => ['nullable', 'string', 'max:255'],
            'poll_interval_seconds' => ['required', 'integer', 'min:3', 'max:5'],
            'voice_enabled' => ['boolean'],
            'is_active' => ['boolean'],
            'room_ids' => ['array'],
            'room_ids.*' => ['integer', Rule::exists('rooms', 'id')->where('clinic_id', $clinicId)],
        ]);

        if ($this->displayScreen === null) {
            $created = DisplayScreen::createWithToken([
                'clinic_id' => $clinicId,
                'name' => $validated['name'],
                'code' => Str::lower($validated['code']),
                'footer_text' => $validated['footer_text'] ?: null,
                'poll_interval_seconds' => $validated['poll_interval_seconds'],
                'voice_enabled' => $validated['voice_enabled'],
                'is_active' => $validated['is_active'],
            ]);
            $this->displayScreen = $created['screen'];
            $this->plainToken = $created['plain_token'];
        } else {
            $this->displayScreen->update([
                'name' => $validated['name'],
                'code' => Str::lower($validated['code']),
                'footer_text' => $validated['footer_text'] ?: null,
                'poll_interval_seconds' => $validated['poll_interval_seconds'],
                'voice_enabled' => $validated['voice_enabled'],
                'is_active' => $validated['is_active'],
            ]);
        }

        $this->displayScreen->rooms()->sync($this->room_ids);
        $this->dispatch('toast', message: 'Pantalla guardada.', type: 'ok');
    }

    public function rotateToken(): void
    {
        if ($this->displayScreen === null) {
            return;
        }
        $this->authorize('display_screens.manage');
        $this->plainToken = $this->displayScreen->rotateToken();
    }

    public function addMedia(): void
    {
        if ($this->displayScreen === null) {
            return;
        }
        $this->authorize('display_screens.manage');

        $rules = [
            'media_title' => ['nullable', 'string', 'max:120'],
            'media_kind' => ['required', Rule::in(['image', 'video', 'youtube'])],
        ];

        if ($this->media_kind === 'youtube') {
            $rules['media_youtube_url'] = ['required', 'url', 'max:500'];
        } else {
            $rules['media_file'] = ['required', 'file', 'max:51200'];
        }

        $this->validate($rules);

        $path = null;
        $external = null;
        if ($this->media_kind === 'youtube') {
            $external = $this->media_youtube_url;
        } else {
            $path = $this->media_file->store('display-media', 'public');
        }

        DisplayMediaItem::query()->create([
            'clinic_id' => $this->displayScreen->clinic_id,
            'display_screen_id' => $this->displayScreen->id,
            'kind' => DisplayMediaKind::from($this->media_kind),
            'title' => $this->media_title ?: null,
            'path' => $path,
            'external_url' => $external,
            'sort_order' => (int) DisplayMediaItem::query()->where('display_screen_id', $this->displayScreen->id)->max('sort_order') + 1,
        ]);

        $this->reset('media_title', 'media_youtube_url', 'media_file');
        $this->media_kind = 'image';
        $this->dispatch('toast', message: 'Contenido agregado al carrusel.', type: 'ok');
    }

    public function removeMedia(int $id): void
    {
        $this->authorize('display_screens.manage');
        DisplayMediaItem::query()->whereKey($id)->where('display_screen_id', $this->displayScreen?->id)->delete();
    }

    public function with(): array
    {
        return [
            'rooms' => Room::query()->where('is_active', true)->orderBy('sort_order')->get(),
            'mediaItems' => $this->displayScreen
                ? DisplayMediaItem::query()->where('display_screen_id', $this->displayScreen->id)->orderBy('sort_order')->get()
                : collect(),
        ];
    }
}; ?>

<div>
    <x-page-header :title="$displayScreen ? 'Editar pantalla TV' : 'Nueva pantalla TV'" subtitle="Token secreto en la URL del televisor.">
        <x-slot:actions>
            <a href="{{ route('settings.display-screens.index') }}" wire:navigate class="btn-outline">Volver</a>
        </x-slot:actions>
    </x-page-header>

    @if ($plainToken)
        <div class="card p-4 mb-4 border-l-4 border-warn bg-warn/5">
            <p class="font-semibold text-sm">Guarda este token ahora (solo se muestra una vez):</p>
            <p class="font-mono text-xs break-all mt-1">{{ $plainToken }}</p>
            <p class="text-xs text-muted mt-2">URL: {{ route('display.screen', ['code' => $displayScreen->code, 'token' => $plainToken]) }}</p>
        </div>
    @endif

    <form wire:submit="save" class="card p-6 space-y-4 max-w-2xl">
        <div>
            <label class="label">Nombre de la pantalla</label>
            <input type="text" wire:model="name" class="input w-full" required>
            @error('name') <p class="text-danger text-xs mt-1">{{ $message }}</p> @enderror
        </div>
        <div>
            <label class="label">Código en URL</label>
            <input type="text" wire:model="code" class="input w-full font-mono" required placeholder="recepcion-principal">
            @error('code') <p class="text-danger text-xs mt-1">{{ $message }}</p> @enderror
        </div>
        <div>
            <label class="label">Texto del pie</label>
            <input type="text" wire:model="footer_text" class="input w-full" placeholder="Agenda tu cita en www...">
        </div>
        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="label">Actualización (segundos)</label>
                <input type="number" wire:model="poll_interval_seconds" min="3" max="5" class="input w-full">
            </div>
            <div class="flex flex-col gap-2 pt-6">
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="voice_enabled" class="size-4 rounded"> Voz al llamar</label>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="is_active" class="size-4 rounded"> Pantalla activa</label>
            </div>
        </div>
        <div>
            <p class="label mb-2">Consultorios visibles</p>
            <div class="flex flex-wrap gap-2">
                @foreach ($rooms as $room)
                    <label class="inline-flex items-center gap-2 rounded-lg border border-line px-3 py-2 text-sm">
                        <input type="checkbox" value="{{ $room->id }}" wire:model="room_ids">
                        <span class="font-mono text-xs">{{ $room->short_code }}</span> {{ $room->name }}
                    </label>
                @endforeach
            </div>
        </div>
        <div class="flex gap-2">
            <button type="submit" class="btn-primary">Guardar</button>
            @if ($displayScreen)
                <button type="button" class="btn-outline" wire:click="rotateToken">Regenerar token</button>
            @endif
        </div>
    </form>

    @if ($displayScreen)
        <div class="card p-6 mt-6 max-w-2xl space-y-4">
            <h2 class="font-semibold">Carrusel multimedia</h2>
            <ul class="text-sm space-y-2">
                @foreach ($mediaItems as $item)
                    <li wire:key="media-{{ $item->id }}" class="flex justify-between items-center border-b border-line/40 pb-2">
                        <span>{{ $item->kind->value }} — {{ $item->title ?? 'Sin título' }}</span>
                        <button type="button" class="text-danger text-xs" wire:click="removeMedia({{ $item->id }})">Quitar</button>
                    </li>
                @endforeach
            </ul>
            <div class="grid gap-3">
                <input type="text" wire:model="media_title" class="input" placeholder="Título (opcional)">
                <select wire:model="media_kind" class="input">
                    <option value="image">Imagen</option>
                    <option value="video">Video MP4</option>
                    <option value="youtube">YouTube</option>
                </select>
                @if ($media_kind === 'youtube')
                    <input type="url" wire:model="media_youtube_url" class="input" placeholder="https://www.youtube.com/watch?v=...">
                @else
                    <input type="file" wire:model="media_file" class="input" accept="{{ $media_kind === 'video' ? 'video/mp4' : 'image/*' }}">
                @endif
                <button type="button" class="btn-outline" wire:click="addMedia">Agregar al carrusel</button>
            </div>
        </div>
    @endif
</div>

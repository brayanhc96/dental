<?php

use App\Enums\FileCategory;
use App\Models\Patient;
use App\Models\PatientFile;
use App\Services\AuditLogger;
use App\Services\PatientMediaService;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

/**
 * Galería clínica: fotos, radiografías y documentos en disco privado.
 * Ver: clinical.view. Subir: clinical.edit. Borrar: patient_files.delete.
 */
new class extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $patientId = 0;

    /** @var array<int, \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null> */
    public array $pendingUploads = [];

    public string $category = 'photo_intraoral';

    public string $takenOn = '';

    public string $description = '';

    public string $teeth = '';

    public string $filterCategory = 'all';

    public function mount(int $patientId): void
    {
        $this->patientId = $patientId;
        $this->authorizeView();
    }

    public function updatedPendingUploads(): void
    {
        $this->resetErrorBag('pendingUploads');
    }

    public function upload(AuditLogger $audit, PatientMediaService $media): void
    {
        $this->authorizeView();
        abort_unless(auth()->user()?->can('clinical.edit'), 403);

        $this->resetErrorBag();

        $validated = $this->validate([
            'pendingUploads' => ['required', 'array', 'min:1'],
            'pendingUploads.*' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:'.PatientMediaService::MAX_KILOBYTES],
            'category' => ['required', Rule::enum(FileCategory::class)],
            'takenOn' => ['nullable', 'date', 'before_or_equal:today'],
            'description' => ['nullable', 'string', 'max:255'],
            'teeth' => ['nullable', 'regex:/^(\d{1,2}(,\s*\d{1,2})*)?$/'],
        ], [
            'pendingUploads.required' => 'Selecciona al menos un archivo.',
            'pendingUploads.*.mimes' => 'Sube una imagen (JPG, PNG o WebP) o un PDF.',
            'pendingUploads.*.max' => 'Cada archivo supera 10 MB.',
        ]);

        $patient = Patient::query()->findOrFail($this->patientId);
        $teeth = $this->teethList($validated['teeth'] ?? '');
        $takenOn = filled($validated['takenOn'] ?? null) ? $validated['takenOn'] : null;
        $description = filled($validated['description'] ?? null) ? $validated['description'] : null;
        $category = FileCategory::from($validated['category']);
        $count = 0;

        foreach ($this->pendingUploads as $uploaded) {
            if ($uploaded === null) {
                continue;
            }

            $record = $media->store(
                $patient,
                $uploaded,
                $category,
                (int) auth()->id(),
                $takenOn,
                $teeth,
                $description,
            );

            $audit->log('patient_file.uploaded', $record, [], [
                'patient_id' => $patient->id,
                'category' => $category->value,
            ]);
            $count++;
        }

        $this->reset(['pendingUploads', 'takenOn', 'description', 'teeth']);
        $this->category = FileCategory::PhotoIntraoral->value;
        session()->flash('status', $count === 1 ? 'Archivo guardado en la ficha.' : "Se guardaron {$count} archivos en la ficha.");
    }

    public function deleteFile(int $fileId, AuditLogger $audit, PatientMediaService $media): void
    {
        $this->authorizeView();
        abort_unless(auth()->user()?->can('patient_files.delete'), 403);

        $file = PatientFile::query()
            ->where('patient_id', $this->patientId)
            ->whereKey($fileId)
            ->firstOrFail();

        $snapshot = $file->only(['category', 'original_name', 'patient_id']);
        $media->purgeFromDisk($file);
        $file->delete();

        $audit->log('patient_file.deleted', null, $snapshot, ['patient_file_id' => $fileId]);
        session()->flash('status', 'Archivo eliminado de la ficha.');
    }

    private function authorizeView(): void
    {
        $patient = Patient::query()->findOrFail($this->patientId);
        abort_unless(auth()->user()?->can('viewClinical', $patient), 403);
    }

    /** @return list<int>|null */
    private function teethList(string $raw): ?array
    {
        $numbers = array_values(array_filter(array_map(fn (string $n) => (int) trim($n), explode(',', $raw)), fn (int $n) => $n > 0));

        return $numbers === [] ? null : $numbers;
    }

    public function with(): array
    {
        $query = PatientFile::query()
            ->where('patient_id', $this->patientId)
            ->orderByDesc('taken_on')
            ->orderByDesc('id');

        if ($this->filterCategory !== 'all') {
            $query->where('category', $this->filterCategory);
        }

        $files = $query->limit(100)->get();

        $viewerItems = $files->map(fn (PatientFile $item) => [
            'id' => $item->id,
            'label' => $item->category->label(),
            'name' => $item->original_name,
            'preview' => str_starts_with($item->mime, 'image/')
                ? route('patients.files.preview', [$this->patientId, $item->id, 'thumb' => 0])
                : null,
            'thumb' => str_starts_with($item->mime, 'image/')
                ? route('patients.files.preview', [$this->patientId, $item->id, 'thumb' => 1])
                : null,
        ])->values()->all();

        return [
            'files' => $files,
            'viewerItems' => $viewerItems,
            'canUpload' => auth()->user()?->can('clinical.edit') ?? false,
            'canDelete' => auth()->user()?->can('patient_files.delete') ?? false,
            'categories' => FileCategory::cases(),
        ];
    }
}; ?>

<div
    class="space-y-4"
    x-data="patientImagingViewer(@js($viewerItems))"
    @keydown.escape.window="closeViewer()"
>
    @if (session('status'))
        <p class="rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif

    @if ($canUpload)
        <form wire:submit="upload" class="card grid gap-4 p-5 sm:grid-cols-2" novalidate enctype="multipart/form-data">
            <h2 class="sm:col-span-2 text-sm font-semibold uppercase tracking-wide text-mute">Subir archivos</h2>

            <div
                class="sm:col-span-2 rounded-xl border border-dashed border-line bg-card-2 px-4 py-8 text-center"
                x-on:dragover.prevent
                x-on:drop.prevent="$refs.galleryInput?.click()"
            >
                <label for="gallery-files" class="cursor-pointer space-y-2">
                    <span class="block text-sm font-medium text-ink">Arrastra aquí o haz clic para elegir</span>
                    <span class="block text-xs text-mute">JPG, PNG, WebP o PDF · máximo 10 MB por archivo · varios a la vez</span>
                </label>
                <input
                    id="gallery-files"
                    x-ref="galleryInput"
                    type="file"
                    wire:model="pendingUploads"
                    accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf"
                    class="sr-only"
                    multiple
                >
                <div wire:loading wire:target="pendingUploads" class="mt-2 text-sm text-mute" role="status">Preparando archivos…</div>
                @error('pendingUploads')<p class="field-error mt-2" role="alert">{{ $message }}</p>@enderror
                @error('pendingUploads.*')<p class="field-error mt-2" role="alert">{{ $message }}</p>@enderror

                @if (count($pendingUploads) > 0)
                    <ul class="mt-4 space-y-1 text-left text-sm text-ink-2">
                        @foreach ($pendingUploads as $pending)
                            @if ($pending)
                                <li class="truncate">{{ $pending->getClientOriginalName() }}</li>
                            @endif
                        @endforeach
                    </ul>
                @endif
            </div>

            <x-select name="category" label="Categoría" wire:model="category" :placeholder="null">
                @foreach ($categories as $option)
                    <option value="{{ $option->value }}">{{ $option->label() }}</option>
                @endforeach
            </x-select>
            <x-input name="takenOn" type="date" label="Fecha de la imagen" wire:model="takenOn" />
            <x-input name="teeth" label="Piezas (opcional)" wire:model="teeth" hint="Números separados por coma, ej. 16, 17." />
            <x-input name="description" class="sm:col-span-2" label="Descripción (opcional)" wire:model="description" maxlength="255" />

            <div class="sm:col-span-2 flex justify-end">
                <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="upload,pendingUploads">Guardar en la ficha</button>
            </div>
        </form>
    @endif

    <section class="card p-5" aria-labelledby="gallery-title">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <h2 id="gallery-title" class="text-sm font-semibold uppercase tracking-wide text-mute">Galería clínica</h2>
            <label class="flex items-center gap-2 text-sm text-ink-2">
                <span class="text-mute">Filtrar</span>
                <select wire:model.live="filterCategory" class="field py-1.5 text-sm">
                    <option value="all">Todas las categorías</option>
                    @foreach ($categories as $option)
                        <option value="{{ $option->value }}">{{ $option->label() }}</option>
                    @endforeach
                </select>
            </label>
        </div>

        @if ($files->isEmpty())
            <x-empty-state icon="ph-images" title="Todavía no hay fotos ni radiografías">
                @if ($canUpload)
                    Sube fotos, radiografías o documentos del paciente con el formulario de arriba.
                @else
                    Aquí aparecerán las fotos y radiografías que subió el odontólogo.
                @endif
            </x-empty-state>
        @else
            <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                @foreach ($files as $item)
                    @php
                        $isImage = str_starts_with($item->mime, 'image/');
                        $thumbUrl = $isImage ? route('patients.files.preview', [$patientId, $item->id, 'thumb' => 1]) : null;
                    @endphp
                    <li class="group flex flex-col overflow-hidden rounded-xl border border-line bg-card">
                        <button
                            type="button"
                            class="relative aspect-[4/3] w-full overflow-hidden bg-ink/5 text-left focus:outline-none focus-visible:ring-2 focus-visible:ring-accent"
                            @if ($isImage)
                                x-on:click="openViewer({{ $item->id }})"
                            @endif
                            @disabled(! $isImage)
                        >
                            @if ($thumbUrl)
                                <img src="{{ $thumbUrl }}" alt="" class="h-full w-full object-cover transition group-hover:scale-[1.02]" loading="lazy">
                            @else
                                <div class="flex h-full flex-col items-center justify-center gap-2 text-mute">
                                    <i class="ph ph-file-pdf text-3xl" aria-hidden="true"></i>
                                    <span class="px-2 text-center text-xs">PDF</span>
                                </div>
                            @endif
                            <span class="absolute left-2 top-2 rounded-md bg-ink/70 px-2 py-0.5 text-[10px] font-medium uppercase tracking-wide text-white">
                                {{ $item->category->label() }}
                            </span>
                        </button>

                        <div class="flex flex-1 flex-col gap-1 p-3 text-sm">
                            <p class="truncate font-medium text-ink" title="{{ $item->original_name }}">{{ $item->original_name }}</p>
                            <p class="text-xs text-mute tabular-nums">
                                {{ $item->taken_on?->format('d/m/Y') ?? 'Sin fecha' }}
                                · {{ number_format($item->size_bytes / 1024, 0) }} KB
                            </p>
                            @if ($item->teeth)
                                <p class="text-xs text-mute">Piezas: {{ implode(', ', $item->teeth) }}</p>
                            @endif
                            @if ($item->description)
                                <p class="line-clamp-2 text-xs text-ink-2">{{ $item->description }}</p>
                            @endif

                            <div class="mt-auto flex flex-wrap gap-2 pt-2">
                                @if ($isImage)
                                    <button type="button" class="btn-outline text-xs" x-on:click="openViewer({{ $item->id }})">Ampliar</button>
                                @endif
                                <a class="btn-outline text-xs" href="{{ route('patients.files.download', [$patientId, $item->id]) }}">Descargar</a>
                                @if ($canDelete)
                                    <button
                                        type="button"
                                        class="btn-outline text-xs text-danger border-danger/30 hover:bg-danger/10"
                                        wire:click="deleteFile({{ $item->id }})"
                                        wire:confirm="¿Eliminar este archivo de la ficha del paciente?"
                                    >
                                        Eliminar
                                    </button>
                                @endif
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <template x-teleport="body">
        <div
            x-show="open"
            x-cloak
            class="fixed inset-0 z-[80] flex flex-col bg-ink/85"
            role="dialog"
            aria-modal="true"
            aria-label="Visor de imagen clínica"
        >
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-white/10 px-4 py-3 text-white">
                <p class="text-sm font-medium" x-text="primary?.label ?? 'Imagen clínica'"></p>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" class="btn-outline border-white/30 text-xs text-white" x-on:click="toggleCompare()" x-text="compareMode ? 'Vista simple' : 'Comparar antes/después'"></button>
                    <template x-if="compareMode">
                        <select class="field max-w-[12rem] py-1 text-xs" x-model.number="secondaryId">
                            <option value="">Segunda imagen…</option>
                            <template x-for="item in items.filter(i => i.preview)" :key="item.id">
                                <option :value="item.id" x-text="item.name" :disabled="item.id === primaryId"></option>
                            </template>
                        </select>
                    </template>
                    <button type="button" class="btn-outline border-white/30 text-xs text-white" x-on:click="closeViewer()">Cerrar</button>
                </div>
            </div>

            <div class="flex min-h-0 flex-1 flex-col lg:flex-row">
                <div class="flex min-h-0 flex-1 flex-col" :class="compareMode ? 'lg:w-1/2 lg:border-r lg:border-white/10' : ''">
                    <div class="flex flex-wrap gap-2 border-b border-white/10 px-4 py-2">
                        <button type="button" class="btn-outline border-white/30 text-xs text-white" x-on:click="zoomOut()">−</button>
                        <button type="button" class="btn-outline border-white/30 text-xs text-white" x-on:click="zoomIn()">+</button>
                        <button type="button" class="btn-outline border-white/30 text-xs text-white" x-on:click="rotateLeft()">↺</button>
                        <button type="button" class="btn-outline border-white/30 text-xs text-white" x-on:click="rotateRight()">↻</button>
                    </div>
                    <div class="flex min-h-0 flex-1 items-center justify-center overflow-auto p-4">
                        <img
                            x-show="primary?.preview"
                            :src="primary?.preview"
                            alt=""
                            class="max-h-full max-w-full origin-center transition-transform"
                            :style="`transform: scale(${zoom}) rotate(${rotate}deg)`"
                        >
                    </div>
                </div>

                <template x-if="compareMode">
                    <div class="flex min-h-0 flex-1 flex-col lg:w-1/2">
                        <div class="flex flex-wrap gap-2 border-b border-white/10 px-4 py-2">
                            <span class="self-center text-xs text-white/70">Comparación</span>
                            <button type="button" class="btn-outline border-white/30 text-xs text-white" x-on:click="zoomOut('secondary')">−</button>
                            <button type="button" class="btn-outline border-white/30 text-xs text-white" x-on:click="zoomIn('secondary')">+</button>
                            <button type="button" class="btn-outline border-white/30 text-xs text-white" x-on:click="rotateLeft('secondary')">↺</button>
                            <button type="button" class="btn-outline border-white/30 text-xs text-white" x-on:click="rotateRight('secondary')">↻</button>
                        </div>
                        <div class="flex min-h-0 flex-1 items-center justify-center overflow-auto p-4">
                            <img
                                x-show="secondary?.preview"
                                :src="secondary?.preview"
                                alt=""
                                class="max-h-full max-w-full origin-center transition-transform"
                                :style="`transform: scale(${secondaryZoom}) rotate(${secondaryRotate}deg)`"
                            >
                            <p x-show="!secondary?.preview" class="text-sm text-white/60">Elige la segunda imagen para comparar.</p>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </template>
</div>

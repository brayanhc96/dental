<?php

use App\Enums\FileCategory;
use App\Enums\MediaCategory;
use App\Enums\MediaDocumentType;
use App\Models\Patient;
use App\Models\PatientFile;
use App\Services\AuditLogger;
use App\Services\MediaService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

/**
 * Galería clínica del paciente (Oleada 7): fotos, radiografías y documentos en disco privado.
 * Ver: clinical.view. Subir: clinical.edit (odontólogo y admin). Tipos: JPG, PNG, WebP, PDF; máximo 10 MB.
 *
 * Módulo media (réplica DentalPin, 2026-12-04): categoría y vista de cada foto/radiografía,
 * miniaturas, fecha desde EXIF, filtros, visor con anterior/siguiente, pareja antes/después,
 * edición de datos, etiquetas, documentos con tipo administrativo y archivado.
 * Miniaturas y visor: media.documents.read. Editar, emparejar y archivar: media.documents.write.
 */
new class extends Component
{
    use WithFileUploads;

    private const PAGE = 60;

    #[Locked]
    public int $patientId = 0;

    public $file = null;

    public string $category = 'photo';

    public string $takenOn = '';

    public string $description = '';

    public string $teeth = '';

    // Módulo media: clasificación y datos extra al subir.
    public string $mediaCategory = 'intraoral';

    public string $mediaSubtype = 'frontal';

    public string $title = '';

    public string $tags = '';

    public string $documentType = '';

    // Filtros de la galería.
    public string $filterCategory = '';

    public string $filterSubtype = '';

    public string $filterFrom = '';

    public string $filterTo = '';

    public string $filterPair = '';

    public string $filterTag = '';

    public string $filterDocumentType = '';

    #[Locked]
    public int $limit = self::PAGE;

    // Visor.
    public ?int $viewerId = null;

    public bool $comparing = false;

    public bool $pickingPair = false;

    // Edición de datos.
    public ?int $editingId = null;

    public string $editTitle = '';

    public string $editDescription = '';

    public string $editTakenOn = '';

    public string $editTeeth = '';

    public string $editTags = '';

    public string $editCategory = '';

    public string $editSubtype = '';

    public string $editDocumentType = '';

    public function mount(int $patientId): void
    {
        $this->patientId = $patientId;
        $this->authorizeView();
    }

    public function updatedMediaCategory(): void
    {
        $this->mediaSubtype = MediaCategory::tryFrom($this->mediaCategory)?->firstSubtype() ?? '';
    }

    public function updatedCategory(): void
    {
        if ($this->category === FileCategory::Radiograph->value) {
            $this->mediaCategory = MediaCategory::Xray->value;
            $this->mediaSubtype = MediaCategory::Xray->firstSubtype();
        } elseif ($this->category === FileCategory::Photo->value && $this->mediaCategory === MediaCategory::Xray->value) {
            $this->mediaCategory = MediaCategory::Intraoral->value;
            $this->mediaSubtype = MediaCategory::Intraoral->firstSubtype();
        }
    }

    public function updatedFilterFrom(): void
    {
        $this->filterFrom = $this->validDate($this->filterFrom);
        $this->limit = self::PAGE;
    }

    public function updatedFilterTo(): void
    {
        $this->filterTo = $this->validDate($this->filterTo);
        $this->limit = self::PAGE;
    }

    private function validDate(string $value): string
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : '';
    }

    public function updatedFilterCategory(): void
    {
        $this->filterSubtype = '';
        $this->limit = self::PAGE;
    }

    public function updatedEditCategory(): void
    {
        $this->editSubtype = '';
    }

    public function upload(AuditLogger $audit): void
    {
        $this->authorizeView();
        abort_unless(auth()->user()?->can('clinical.edit'), 403);

        $this->resetErrorBag();

        $validated = $this->validate([
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,gif,pdf', 'max:10240'],
            'category' => ['required', Rule::enum(FileCategory::class)],
            'takenOn' => ['nullable', 'date', 'before_or_equal:today'],
            'description' => ['nullable', 'string', 'max:255'],
            'teeth' => ['nullable', 'regex:/^(\d{1,2}(,\s*\d{1,2})*)?$/'],
            'title' => ['nullable', 'string', 'max:255'],
            'tags' => ['nullable', 'string', 'max:300'],
            'mediaCategory' => ['nullable', Rule::enum(MediaCategory::class)],
            'mediaSubtype' => ['nullable', 'string', 'max:40'],
            'documentType' => ['nullable', Rule::enum(MediaDocumentType::class)],
        ], [
            'file.mimes' => 'Sube una imagen (JPG, PNG, WebP o GIF) o un PDF.',
            'file.max' => 'El archivo supera 10 MB.',
        ]);

        $media = app(MediaService::class);
        $kind = FileCategory::from($validated['category']);
        $docType = null;
        if (! in_array($kind, [FileCategory::Photo, FileCategory::Radiograph], true) && filled($validated['documentType'] ?? null)) {
            $docType = MediaDocumentType::from($validated['documentType']);
            $kind = $docType->fileCategory();
        }
        $classification = $media->classify($kind, $this->mediaCategory, $this->mediaSubtype);

        // Fotos y radiografías van a la galería con miniatura y visor: deben ser imágenes.
        if (in_array($kind, [FileCategory::Photo, FileCategory::Radiograph], true) && ! str_starts_with((string) $this->file->getMimeType(), 'image/')) {
            $this->addError('file', 'Una foto o radiografía debe ser una imagen (JPG, PNG, WebP o GIF). Para un PDF elige «Documento».');

            return;
        }

        $patient = Patient::query()->findOrFail($this->patientId);
        $path = $this->file->store('patients/'.$patient->id.'/files', 'local');

        $record = PatientFile::query()->create([
            'patient_id' => $patient->id,
            'category' => $kind->value,
            'disk' => 'local',
            'path' => $path,
            'original_name' => mb_substr((string) $this->file->getClientOriginalName(), 0, 200),
            'mime' => (string) $this->file->getMimeType(),
            'size_bytes' => (int) $this->file->getSize(),
            'taken_on' => $validated['takenOn'] ?: null,
            'teeth' => $this->teethList($validated['teeth'] ?? ''),
            'description' => filled($validated['description'] ?? null) ? $validated['description'] : null,
            'uploaded_by' => auth()->id(),
            'title' => filled($validated['title'] ?? null) ? trim($validated['title']) : null,
            'media_category' => $classification['media_category'],
            'media_subtype' => $classification['media_subtype'],
            'document_type' => $docType?->value,
            'tags' => $media->normalizeTags($validated['tags'] ?? null),
        ]);

        $media->afterUpload($record);

        $audit->log('patient_file.uploaded', $record, [], ['patient_id' => $patient->id, 'category' => $kind->value]);

        $this->reset(['file', 'takenOn', 'description', 'teeth', 'title', 'tags', 'documentType']);
        $this->category = 'photo';
        $this->mediaCategory = MediaCategory::Intraoral->value;
        $this->mediaSubtype = MediaCategory::Intraoral->firstSubtype();
        session()->flash('status', 'Archivo guardado en la ficha.');
    }

    // ── Visor ──────────────────────────────────────────────────────────

    public function openViewer(int $id): void
    {
        $this->authorizeView();
        $this->viewerId = $this->findFile($id)->id;
        $this->comparing = false;
        $this->pickingPair = false;
    }

    public function closeViewer(): void
    {
        $this->viewerId = null;
        $this->comparing = false;
        $this->pickingPair = false;
    }

    public function step(int $direction): void
    {
        if ($this->viewerId === null) {
            return;
        }
        $current = $this->findFile($this->viewerId);
        $ids = $current->isGalleryMedia()
            ? $this->galleryQuery()->limit($this->limit)->pluck('id')->all()
            : $this->documentsQuery()->limit(100)->pluck('id')->all();
        $index = array_search($current->id, $ids, true);
        if ($index === false) {
            return;
        }
        $next = $ids[$index + ($direction < 0 ? -1 : 1)] ?? null;
        if ($next !== null) {
            $this->viewerId = (int) $next;
            $this->comparing = false;
            $this->pickingPair = false;
        }
    }

    public function toggleCompare(): void
    {
        $this->comparing = ! $this->comparing;
        $this->pickingPair = false;
    }

    public function startPairing(): void
    {
        $this->authorizeWrite();
        $this->pickingPair = true;
    }

    public function pairWith(int $otherId): void
    {
        $this->authorizeWrite();
        abort_if($this->viewerId === null, 404);

        app(MediaService::class)->pair($this->findFile($this->viewerId), $this->findFile($otherId));
        $this->pickingPair = false;
        $this->comparing = true;
    }

    public function unpair(): void
    {
        $this->authorizeWrite();
        abort_if($this->viewerId === null, 404);

        app(MediaService::class)->unpair($this->findFile($this->viewerId));
        $this->comparing = false;
    }

    // ── Edición y archivado ────────────────────────────────────────────

    public function startEdit(int $id): void
    {
        $this->authorizeWrite();
        $item = $this->findFile($id);

        // El diálogo de edición se abre solo: si venía del visor, el visor se cierra (si no, lo taparía).
        $this->closeViewer();
        $this->editingId = $item->id;
        $this->editTitle = (string) ($item->title ?? '');
        $this->editDescription = (string) ($item->description ?? '');
        $this->editTakenOn = $item->taken_on?->format('Y-m-d') ?? '';
        $this->editTeeth = $item->teeth ? implode(', ', $item->teeth) : '';
        $this->editTags = $item->tags ? implode(', ', $item->tags) : '';
        $this->editCategory = $item->media_category?->value ?? '';
        $this->editSubtype = (string) ($item->media_subtype ?? '');
        $this->editDocumentType = $item->document_type?->value ?? '';
        $this->resetErrorBag();
    }

    public function cancelEdit(): void
    {
        $this->editingId = null;
        $this->resetErrorBag();
    }

    public function saveEdit(): void
    {
        $this->authorizeWrite();
        abort_if($this->editingId === null, 404);
        $item = $this->findFile($this->editingId);

        $validated = $this->validate([
            'editTitle' => ['nullable', 'string', 'max:255'],
            'editDescription' => ['nullable', 'string', 'max:255'],
            'editTakenOn' => ['nullable', 'date', 'before_or_equal:today'],
            'editTeeth' => ['nullable', 'regex:/^(\d{1,2}(,\s*\d{1,2})*)?$/'],
            'editTags' => ['nullable', 'string', 'max:300'],
            'editCategory' => ['nullable', Rule::enum(MediaCategory::class)],
            'editSubtype' => ['nullable', 'string', 'max:40'],
            'editDocumentType' => ['nullable', Rule::enum(MediaDocumentType::class)],
        ], [], [
            'editTakenOn' => 'fecha', 'editTeeth' => 'piezas', 'editTitle' => 'título',
        ]);

        $data = [
            'title' => $validated['editTitle'],
            'description' => $validated['editDescription'],
            'taken_on' => $validated['editTakenOn'],
            'teeth' => $this->teethList($validated['editTeeth'] ?? '') ?? [],
            'tags' => $validated['editTags'],
        ];
        if ($item->isGalleryMedia()) {
            $data['media_category'] = $validated['editCategory'] ?: null;
            $data['media_subtype'] = $validated['editSubtype'] ?: null;
        } else {
            $data['document_type'] = $validated['editDocumentType'] ?: null;
        }

        try {
            app(MediaService::class)->updateMetadata($item, $data);
        } catch (\Illuminate\Validation\ValidationException $e) {
            foreach ($e->errors() as $key => $messages) {
                $this->addError(match ($key) {
                    'mediaCategory' => 'editCategory',
                    'mediaSubtype' => 'editSubtype',
                    'documentType' => 'editDocumentType',
                    default => $key,
                }, $messages[0]);
            }

            return;
        }

        $this->editingId = null;
        session()->flash('status', 'Datos del archivo actualizados.');
    }

    public function archive(int $id): void
    {
        $this->authorizeWrite();
        $item = $this->findFile($id);

        app(MediaService::class)->archive($item);

        if ($this->viewerId === $item->id) {
            $this->closeViewer();
        }
        if ($this->editingId === $item->id) {
            $this->editingId = null;
        }
        session()->flash('status', 'Archivo archivado. Se conserva en la historia clínica.');
    }

    public function loadMore(): void
    {
        $this->limit += self::PAGE;
    }

    public function clearFilters(): void
    {
        $this->reset(['filterCategory', 'filterSubtype', 'filterFrom', 'filterTo', 'filterPair', 'filterTag']);
        $this->limit = self::PAGE;
    }

    private function authorizeView(): void
    {
        $patient = Patient::query()->findOrFail($this->patientId);
        abort_unless(auth()->user()?->can('viewClinical', $patient), 403);
    }

    private function authorizeWrite(): void
    {
        $this->authorizeView();
        abort_unless(auth()->user()?->can('media.documents.write'), 403);
    }

    private function findFile(int $id): PatientFile
    {
        return PatientFile::query()->where('patient_id', $this->patientId)->findOrFail($id);
    }

    /** @return \Illuminate\Database\Eloquent\Builder<PatientFile> */
    private function galleryQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return app(MediaService::class)->galleryQuery($this->patientId, [
            'category' => $this->filterCategory,
            'subtype' => $this->filterSubtype,
            'from' => $this->filterFrom,
            'to' => $this->filterTo,
            'pair' => $this->filterPair,
            'tag' => $this->filterTag,
        ]);
    }

    /** @return \Illuminate\Database\Eloquent\Builder<PatientFile> */
    private function documentsQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return app(MediaService::class)->documentsQuery($this->patientId, $this->filterDocumentType ?: null);
    }

    /** @return list<int>|null */
    private function teethList(string $raw): ?array
    {
        $numbers = array_values(array_filter(array_map(fn (string $n) => (int) trim($n), explode(',', $raw)), fn (int $n) => $n > 0));

        return $numbers === [] ? null : $numbers;
    }

    public function with(): array
    {
        $galleryTotal = (clone $this->galleryQuery())->count();
        $gallery = $this->galleryQuery()->limit($this->limit)->get();
        $documents = $this->documentsQuery()->limit(100)->get();

        $viewer = $this->viewerId !== null
            ? PatientFile::query()->where('patient_id', $this->patientId)->with('pairedFile')->find($this->viewerId)
            : null;
        if ($this->viewerId !== null && $viewer === null) {
            $this->viewerId = null;
        }

        $pairCandidates = collect();
        if ($viewer !== null && $this->pickingPair) {
            $pairCandidates = app(MediaService::class)->galleryQuery($this->patientId, ['pair' => 'unpaired'])
                ->whereKeyNot($viewer->id)
                ->where('mime', 'like', 'image/%')
                ->limit(60)
                ->get();
        }

        $categoryCounts = PatientFile::query()
            ->where('patient_id', $this->patientId)
            ->whereIn('category', [FileCategory::Photo->value, FileCategory::Radiograph->value])
            ->selectRaw('media_category, COUNT(*) as total')
            ->groupBy('media_category')
            ->pluck('total', 'media_category');

        return [
            'files' => $gallery->concat($documents),
            'gallery' => $gallery,
            'galleryTotal' => $galleryTotal,
            'galleryCount' => (int) $categoryCounts->sum(),
            'categoryCounts' => $categoryCounts,
            'documents' => $documents,
            'viewer' => $viewer,
            'pairCandidates' => $pairCandidates,
            'canUpload' => auth()->user()?->can('clinical.edit') ?? false,
            'canWrite' => auth()->user()?->can('media.documents.write') ?? false,
            'canPreview' => auth()->user()?->can('media.documents.read') ?? false,
            'categories' => FileCategory::cases(),
            'mediaCategories' => MediaCategory::cases(),
            'photoCategories' => MediaCategory::forPhotos(),
            'documentTypes' => MediaDocumentType::cases(),
            'uploadSubtypes' => MediaCategory::tryFrom($this->mediaCategory)?->subtypes() ?? [],
            'filterSubtypes' => MediaCategory::tryFrom($this->filterCategory)?->subtypes() ?? [],
            'editSubtypes' => MediaCategory::tryFrom($this->editCategory)?->subtypes() ?? [],
            'hasFilters' => $this->filterCategory !== '' || $this->filterFrom !== '' || $this->filterTo !== '' || $this->filterPair !== '' || $this->filterTag !== '',
        ];
    }
}; ?>

@php
    $isGalleryKind = in_array($category, ['photo', 'radiograph'], true);
    $mediaUrl = fn ($item, $variant) => route('patients.files.show', [$patientId, $item->id]).'?variant='.$variant;
    $fileDate = fn ($item) => $item->taken_on?->format('d/m/Y') ?? $item->created_at?->timezone('America/Lima')->format('d/m/Y') ?? 'Sin fecha';
    $chip = fn (bool $active) => $active
        ? 'rounded-full border border-accent bg-accent-50 px-3 py-1 text-xs font-semibold text-accent'
        : 'rounded-full border border-line px-3 py-1 text-xs text-ink-2 hover:border-accent';
@endphp

<div class="space-y-4">
    @if (session('status'))
        <p class="rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif

    @if ($canUpload)
        <form wire:submit="upload" class="card grid gap-4 p-5 sm:grid-cols-2" novalidate enctype="multipart/form-data">
            <div class="sm:col-span-2">
                <h2 class="text-sm font-semibold uppercase tracking-wide text-mute">Subir archivo</h2>
                <p class="mt-1 text-xs text-mute">Clasifica la imagen para encontrarla luego en su categoría.</p>
            </div>

            <div class="sm:col-span-2">
                <label for="gallery-file" class="field-label">Archivo (JPG, PNG, WebP, GIF o PDF; máximo 10 MB)</label>
                <input id="gallery-file" type="file" wire:model="file" accept=".jpg,.jpeg,.png,.webp,.gif,.pdf,image/jpeg,image/png,image/webp,image/gif,application/pdf" class="field py-2">
                <div wire:loading wire:target="file" class="mt-1 text-sm text-mute" role="status">Cargando archivo…</div>
                @error('file')<p class="field-error" role="alert">{{ $message }}</p>@enderror
            </div>

            <x-select name="category" label="Tipo" wire:model.live="category" :placeholder="null">
                @foreach ($categories as $option)
                    <option value="{{ $option->value }}">{{ $option->label() }}</option>
                @endforeach
            </x-select>
            <x-input name="title" label="Título (opcional)" wire:model="title" maxlength="255" hint="Si lo dejas vacío se usa el nombre del archivo." />

            @if ($isGalleryKind)
                @if ($category === 'photo')
                    <x-select name="mediaCategory" label="Categoría" wire:model.live="mediaCategory" :placeholder="null">
                        @foreach ($photoCategories as $option)
                            <option value="{{ $option->value }}">{{ $option->label() }} — {{ $option->hint() }}</option>
                        @endforeach
                    </x-select>
                @else
                    <div>
                        <p class="field-label">Categoría</p>
                        <p class="field flex items-center bg-bg text-ink-2">Radiografía</p>
                    </div>
                @endif
                <x-select name="mediaSubtype" label="Vista" wire:model="mediaSubtype" placeholder="Sin especificar">
                    @foreach ($uploadSubtypes as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-select>
            @else
                <x-select name="documentType" label="Tipo de documento" wire:model="documentType" placeholder="Sin especificar">
                    @foreach ($documentTypes as $option)
                        <option value="{{ $option->value }}">{{ $option->label() }}</option>
                    @endforeach
                </x-select>
            @endif

            <x-input name="takenOn" type="date" label="Fecha de la imagen" wire:model="takenOn" hint="{{ $isGalleryKind ? 'Si la dejas vacía se toma de la foto (EXIF) cuando la trae.' : '' }}" />
            <x-input name="teeth" label="Piezas (opcional)" wire:model="teeth" hint="Números separados por coma, ej. 16, 17." />
            <x-input name="tags" label="Etiquetas (opcional)" wire:model="tags" hint="Separadas por coma, ej. resina, control." />
            <x-input name="description" label="Descripción (opcional)" wire:model="description" maxlength="255" />

            <div class="sm:col-span-2 flex justify-end">
                <button type="submit" class="btn-primary" wire:loading.attr="disabled">Guardar en la ficha</button>
            </div>
        </form>
    @endif

    {{-- Fotos y radiografías --}}
    <section class="card p-5" aria-labelledby="gallery-title">
        <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
            <h2 id="gallery-title" class="text-sm font-semibold uppercase tracking-wide text-mute">Fotos y radiografías</h2>
            <p class="text-xs text-mute tabular-nums" data-testid="gallery-count">Mostrando {{ $gallery->count() }} de {{ $galleryTotal }}</p>
        </div>

        <ul class="flex flex-wrap gap-2" aria-label="Filtrar por categoría">
            <li>
                <button type="button" wire:click="$set('filterCategory', '')" class="{{ $chip($filterCategory === '') }}" aria-pressed="{{ $filterCategory === '' ? 'true' : 'false' }}">
                    Todas: <span class="tabular-nums">{{ $galleryCount }}</span>
                </button>
            </li>
            @foreach ($mediaCategories as $option)
                <li>
                    <button type="button" wire:click="$set('filterCategory', '{{ $option->value }}')" class="{{ $chip($filterCategory === $option->value) }}" aria-pressed="{{ $filterCategory === $option->value ? 'true' : 'false' }}" title="{{ $option->hint() }}">
                        {{ $option->label() }}: <span class="tabular-nums">{{ (int) ($categoryCounts[$option->value] ?? 0) }}</span>
                    </button>
                </li>
            @endforeach
        </ul>

        <div class="mt-3 grid gap-3 border-b border-line pb-4 sm:grid-cols-2 nav:grid-cols-5">
            @if ($filterSubtypes !== [])
                <x-select name="filterSubtype" label="Vista" wire:model.live="filterSubtype" placeholder="Todas las vistas">
                    @foreach ($filterSubtypes as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-select>
            @endif
            <x-input name="filterFrom" type="date" label="Desde" wire:model.live="filterFrom" />
            <x-input name="filterTo" type="date" label="Hasta" wire:model.live="filterTo" />
            <x-select name="filterPair" label="Antes/después" wire:model.live="filterPair" placeholder="Todas">
                <option value="paired">Emparejadas</option>
                <option value="unpaired">Sin pareja</option>
            </x-select>
            <x-input name="filterTag" label="Etiqueta" wire:model.live.debounce.400ms="filterTag" placeholder="ej. resina" />
            @if ($hasFilters)
                <div class="flex items-end">
                    <button type="button" wire:click="clearFilters" class="btn-ghost text-sm">Quitar filtros</button>
                </div>
            @endif
        </div>

        @if ($gallery->isEmpty())
            <x-empty-state icon="ph-images" title="{{ $hasFilters ? 'Ninguna imagen coincide con los filtros' : 'Todavía no hay fotos ni radiografías' }}">
                @if ($hasFilters)
                    Cambia o quita los filtros para ver más imágenes.
                @elseif ($canUpload)
                    Sube fotos, radiografías o documentos del paciente con el formulario de arriba.
                @else
                    Aquí aparecerán las fotos y radiografías que subió el odontólogo.
                @endif
            </x-empty-state>
        @else
            <ul class="mt-4 grid grid-cols-2 gap-3 xs:grid-cols-3 md:grid-cols-4 xl:grid-cols-6" data-testid="gallery-grid">
                @foreach ($gallery as $item)
                    <li class="group overflow-hidden rounded-lg border border-line bg-card text-sm" wire:key="media-{{ $item->id }}">
                        <button type="button" wire:click="openViewer({{ $item->id }})" class="relative block aspect-square w-full overflow-hidden bg-bg focus-visible:outline focus-visible:outline-2 focus-visible:outline-accent" aria-label="Ver {{ $item->displayTitle() }}">
                            @if ($canPreview && $item->isImage())
                                <img src="{{ $mediaUrl($item, 'thumb') }}" alt="{{ $item->displayTitle() }}" loading="lazy" class="h-full w-full object-cover transition duration-200 ease-out group-hover:scale-[1.03]">
                            @else
                                <span class="flex h-full w-full items-center justify-center text-mute">
                                    <i class="ph-duotone {{ $item->isImage() ? 'ph-image' : 'ph-file-pdf' }} text-4xl" aria-hidden="true"></i>
                                </span>
                            @endif
                            @if ($item->paired_file_id)
                                <span class="absolute left-2 top-2 rounded-full bg-card/90 px-2 py-0.5 text-[11px] font-semibold text-accent">Antes/después</span>
                            @endif
                        </button>
                        <div class="space-y-0.5 p-2.5">
                            <p class="truncate font-semibold text-ink" title="{{ $item->displayTitle() }}">{{ $item->displayTitle() }}</p>
                            <p class="truncate text-xs text-ink-2">
                                {{ $item->media_category?->label() ?? $item->category->label() }}@if ($item->media_subtype) · {{ $item->media_category?->subtypeLabel($item->media_subtype) ?? $item->media_subtype }}@endif
                            </p>
                            <p class="truncate text-xs text-mute" title="{{ $item->original_name }}">{{ $item->original_name }}</p>
                            <p class="text-xs text-mute tabular-nums">{{ $fileDate($item) }} · {{ number_format($item->size_bytes / 1024, 0) }} KB</p>
                            @if ($item->teeth)
                                <p class="text-xs text-mute">Piezas: {{ implode(', ', $item->teeth) }}</p>
                            @endif
                            <div class="flex flex-wrap gap-1 pt-1">
                                <a class="btn-outline h-9 px-2.5 text-xs" href="{{ route('patients.files.download', [$patientId, $item->id]) }}">Descargar</a>
                                @if ($canWrite)
                                    <button type="button" wire:click="startEdit({{ $item->id }})" class="btn-ghost h-9 px-2.5 text-xs">Editar</button>
                                @endif
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
            @if ($galleryTotal > $gallery->count())
                <div class="mt-4 flex justify-center">
                    <button type="button" wire:click="loadMore" class="btn-outline text-sm">Ver más imágenes</button>
                </div>
            @endif
        @endif
    </section>

    {{-- Documentos --}}
    <section class="card p-5" aria-labelledby="documents-title">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <h2 id="documents-title" class="text-sm font-semibold uppercase tracking-wide text-mute">Documentos</h2>
            <div class="w-full sm:w-64">
                <x-select name="filterDocumentType" label="Tipo de documento" wire:model.live="filterDocumentType" placeholder="Todos los tipos">
                    @foreach ($documentTypes as $option)
                        <option value="{{ $option->value }}">{{ $option->label() }}</option>
                    @endforeach
                </x-select>
            </div>
        </div>

        @if ($documents->isEmpty())
            <p class="py-6 text-center text-sm text-mute">No hay documentos{{ $filterDocumentType !== '' ? ' de este tipo' : '' }}.</p>
        @else
            <ul class="divide-y divide-line" data-testid="documents-list">
                @foreach ($documents as $item)
                    <li class="flex flex-wrap items-center gap-3 py-3 text-sm" wire:key="doc-{{ $item->id }}">
                        <i class="ph-duotone {{ $item->isImage() ? 'ph-image' : 'ph-file-text' }} text-2xl text-accent" aria-hidden="true"></i>
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-semibold text-ink" title="{{ $item->displayTitle() }}">{{ $item->displayTitle() }}</p>
                            <p class="truncate text-xs text-mute">
                                {{ $item->document_type?->label() ?? $item->category->label() }} · {{ $item->original_name }} · <span class="tabular-nums">{{ $fileDate($item) }} · {{ number_format($item->size_bytes / 1024, 0) }} KB</span>
                            </p>
                            @if ($item->description)
                                <p class="truncate text-xs text-ink-2">{{ $item->description }}</p>
                            @endif
                        </div>
                        <div class="flex flex-wrap gap-1">
                            @if ($canPreview)
                                <button type="button" wire:click="openViewer({{ $item->id }})" class="btn-ghost h-9 px-2.5 text-xs">Ver</button>
                            @endif
                            <a class="btn-outline h-9 px-2.5 text-xs" href="{{ route('patients.files.download', [$patientId, $item->id]) }}">Descargar</a>
                            @if ($canWrite)
                                <button type="button" wire:click="startEdit({{ $item->id }})" class="btn-ghost h-9 px-2.5 text-xs">Editar</button>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    {{-- Edición de datos --}}
    @if ($editingId !== null)
        @php
            $editing = $files->firstWhere('id', $editingId) ?? \App\Models\PatientFile::query()->where('patient_id', $patientId)->find($editingId);
        @endphp
        <div class="fixed inset-0 z-50 flex items-end justify-center bg-ink/40 p-4 sm:items-center" role="dialog" aria-modal="true" aria-labelledby="edit-file-title" x-data @keydown.escape.window="$wire.cancelEdit()">
            <form wire:submit="saveEdit" class="card max-h-[90vh] w-full max-w-2xl overflow-y-auto p-5" novalidate>
                <div class="mb-4 flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 id="edit-file-title" class="font-display text-base font-bold text-ink">Editar datos del archivo</h2>
                        <p class="truncate text-xs text-mute">{{ $editing?->original_name }}</p>
                    </div>
                    <button type="button" wire:click="cancelEdit" class="btn-ghost px-2" aria-label="Cerrar"><i class="ph ph-x" aria-hidden="true"></i></button>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-input name="editTitle" label="Título" wire:model="editTitle" maxlength="255" />
                    <x-input name="editTakenOn" type="date" label="Fecha de la imagen" wire:model="editTakenOn" />
                    @if ($editing?->isGalleryMedia())
                        @if ($editing->category === \App\Enums\FileCategory::Photo)
                            <x-select name="editCategory" label="Categoría" wire:model.live="editCategory" :placeholder="null">
                                @foreach ($photoCategories as $option)
                                    <option value="{{ $option->value }}">{{ $option->label() }}</option>
                                @endforeach
                            </x-select>
                        @endif
                        <x-select name="editSubtype" label="Vista" wire:model="editSubtype" placeholder="Sin especificar">
                            @foreach ($editSubtypes as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </x-select>
                    @else
                        <x-select name="editDocumentType" label="Tipo de documento" wire:model="editDocumentType" placeholder="Sin especificar">
                            @foreach ($documentTypes as $option)
                                <option value="{{ $option->value }}">{{ $option->label() }}</option>
                            @endforeach
                        </x-select>
                    @endif
                    <x-input name="editTeeth" label="Piezas" wire:model="editTeeth" hint="Números separados por coma." />
                    <x-input name="editTags" label="Etiquetas" wire:model="editTags" hint="Separadas por coma." />
                    <div class="sm:col-span-2">
                        <x-input name="editDescription" label="Descripción" wire:model="editDescription" maxlength="255" />
                    </div>
                </div>
                <div class="mt-5 flex flex-wrap items-center justify-between gap-2">
                    <button type="button" wire:click="archive({{ $editingId }})" wire:confirm="¿Archivar este archivo? Dejará de verse en la ficha, pero se conserva en la historia clínica." class="btn-outline text-sm text-danger">Archivar</button>
                    <div class="flex gap-2">
                        <button type="button" wire:click="cancelEdit" class="btn-outline">Cancelar</button>
                        <button type="submit" class="btn-primary" wire:loading.attr="disabled">Guardar cambios</button>
                    </div>
                </div>
            </form>
        </div>
    @endif

    {{-- Visor --}}
    @if ($viewer !== null)
        @php
            $partner = $viewer->pairedFile;
            $showCompare = $comparing && $partner !== null;
            if ($showCompare) {
                $viewerDate = $viewer->taken_on ?? $viewer->created_at;
                $partnerDate = $partner->taken_on ?? $partner->created_at;
                [$before, $after] = $viewerDate <= $partnerDate ? [$viewer, $partner] : [$partner, $viewer];
            }
        @endphp
        <div class="fixed inset-0 z-50 flex flex-col bg-rail/95 p-3 sm:p-6" role="dialog" aria-modal="true" aria-labelledby="viewer-title"
             x-data
             @keydown.escape.window="$wire.closeViewer()"
             @keydown.arrow-left.window="$wire.step(-1)"
             @keydown.arrow-right.window="$wire.step(1)"
             x-on:touchstart="$el.dataset.x = $event.touches[0].clientX"
             x-on:touchend="(() => { const dx = $event.changedTouches[0].clientX - ($el.dataset.x || 0); if (Math.abs(dx) > 60) { $wire.step(dx > 0 ? -1 : 1) } })()">
            <div class="mx-auto flex w-full max-w-6xl flex-wrap items-center justify-between gap-2 rounded-lg bg-card px-4 py-3">
                <div class="min-w-0">
                    <h2 id="viewer-title" class="truncate font-display text-base font-bold text-ink">{{ $viewer->displayTitle() }}</h2>
                    <p class="truncate text-xs text-mute">
                        {{ $viewer->media_category?->label() ?? $viewer->document_type?->label() ?? $viewer->category->label() }}@if ($viewer->media_subtype) · {{ $viewer->media_category?->subtypeLabel($viewer->media_subtype) }}@endif
                        · <span class="tabular-nums">{{ $fileDate($viewer) }}</span>
                        @if ($viewer->teeth) · Piezas: {{ implode(', ', $viewer->teeth) }} @endif
                        @if ($viewer->tags) · {{ implode(', ', $viewer->tags) }} @endif
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-1">
                    @if ($viewer->isGalleryMedia())
                        @if ($partner !== null)
                            <button type="button" wire:click="toggleCompare" class="btn-outline h-9 px-2.5 text-xs">{{ $comparing ? 'Salir de la comparación' : 'Comparar antes/después' }}</button>
                            @if ($canWrite)
                                <button type="button" wire:click="unpair" class="btn-ghost h-9 px-2.5 text-xs">Quitar pareja</button>
                            @endif
                        @elseif ($canWrite)
                            <button type="button" wire:click="startPairing" class="btn-outline h-9 px-2.5 text-xs">Emparejar antes/después</button>
                        @endif
                    @endif
                    <a class="btn-outline h-9 px-2.5 text-xs" href="{{ route('patients.files.download', [$patientId, $viewer->id]) }}">Descargar</a>
                    @if ($canWrite)
                        <button type="button" wire:click="startEdit({{ $viewer->id }})" class="btn-ghost h-9 px-2.5 text-xs">Editar</button>
                    @endif
                    <button type="button" wire:click="closeViewer" class="btn-ghost px-2" aria-label="Cerrar visor"><i class="ph ph-x" aria-hidden="true"></i></button>
                </div>
            </div>

            <div class="relative mx-auto mt-3 flex min-h-0 w-full max-w-6xl flex-1 items-center justify-center gap-3">
                <button type="button" wire:click="step(-1)" class="btn-outline absolute left-0 z-10 bg-card px-2" aria-label="Anterior"><i class="ph ph-caret-left" aria-hidden="true"></i></button>

                @if (! $canPreview)
                    <div class="rounded-lg bg-card p-6 text-center text-sm text-ink">
                        <p>No tienes permiso para la vista previa de archivos clínicos.</p>
                        <a class="btn-primary mt-3" href="{{ route('patients.files.download', [$patientId, $viewer->id]) }}">Descargar</a>
                    </div>
                @elseif ($showCompare)
                    <div class="grid h-full w-full grid-cols-1 gap-3 px-10 sm:grid-cols-2" data-testid="compare-view">
                        @foreach ([['Antes', $before], ['Después', $after]] as [$label, $shot])
                            <figure class="flex min-h-0 flex-col items-center justify-center">
                                <img src="{{ $mediaUrl($shot, 'medium') }}" alt="{{ $label }}: {{ $shot->displayTitle() }}" class="max-h-[70vh] max-w-full rounded-md object-contain">
                                <figcaption class="mt-2 rounded-full bg-card px-3 py-1 text-xs font-semibold text-ink">{{ $label }} · <span class="tabular-nums">{{ $fileDate($shot) }}</span></figcaption>
                            </figure>
                        @endforeach
                    </div>
                @elseif ($viewer->isImage())
                    <img src="{{ $mediaUrl($viewer, 'medium') }}" alt="{{ $viewer->displayTitle() }}" class="max-h-[75vh] max-w-full rounded-md object-contain px-10">
                @elseif ($viewer->mime === 'application/pdf')
                    {{-- Sin iframe: el sistema envía X-Frame-Options DENY a todas las páginas (SecurityHeaders). --}}
                    <div class="rounded-lg bg-card p-6 text-center text-sm text-ink">
                        <i class="ph-duotone ph-file-pdf mb-2 text-4xl text-accent" aria-hidden="true"></i>
                        <p>Documento PDF · <span class="tabular-nums">{{ number_format($viewer->size_bytes / 1024, 0) }} KB</span></p>
                        <a class="btn-primary mt-3" href="{{ $mediaUrl($viewer, 'full') }}" target="_blank" rel="noopener">Abrir PDF en otra pestaña</a>
                    </div>
                @else
                    <div class="rounded-lg bg-card p-6 text-center text-sm text-ink">
                        <p>Vista previa no disponible para este tipo de archivo.</p>
                        <a class="btn-primary mt-3" href="{{ route('patients.files.download', [$patientId, $viewer->id]) }}">Descargar</a>
                    </div>
                @endif

                <button type="button" wire:click="step(1)" class="btn-outline absolute right-0 z-10 bg-card px-2" aria-label="Siguiente"><i class="ph ph-caret-right" aria-hidden="true"></i></button>
            </div>

            @if ($pickingPair)
                <div class="mx-auto mt-3 w-full max-w-6xl rounded-lg bg-card p-4" data-testid="pair-picker">
                    <div class="mb-2 flex items-center justify-between gap-2">
                        <p class="text-sm font-semibold text-ink">Elige la imagen que forma pareja con esta:</p>
                        <button type="button" wire:click="$set('pickingPair', false)" class="btn-ghost h-9 px-2.5 text-xs">Cancelar</button>
                    </div>
                    @if ($pairCandidates->isEmpty())
                        <p class="text-sm text-mute">No hay otras imágenes sin pareja. Sube otra primero.</p>
                    @else
                        <ul class="flex gap-2 overflow-x-auto pb-1">
                            @foreach ($pairCandidates as $candidate)
                                <li class="shrink-0" wire:key="cand-{{ $candidate->id }}">
                                    <button type="button" wire:click="pairWith({{ $candidate->id }})" class="block w-24 overflow-hidden rounded-md border border-line text-left hover:border-accent focus-visible:outline focus-visible:outline-2 focus-visible:outline-accent">
                                        <img src="{{ $mediaUrl($candidate, 'thumb') }}" alt="" class="aspect-square w-full object-cover">
                                        <span class="block truncate px-1 py-0.5 text-[11px] text-ink-2">{{ $candidate->displayTitle() }}</span>
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    @error('pair')<p class="field-error mt-2" role="alert">{{ $message }}</p>@enderror
                </div>
            @endif
        </div>
    @endif
</div>

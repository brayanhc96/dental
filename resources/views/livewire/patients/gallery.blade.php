<?php

use App\Enums\FileCategory;
use App\Models\Patient;
use App\Models\PatientFile;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

/**
 * Galería clínica del paciente (Oleada 7): fotos, radiografías y documentos en disco privado.
 * Ver: clinical.view. Subir: clinical.edit (odontólogo y admin). Tipos: JPG, PNG, WebP, PDF; máximo 10 MB.
 */
new class extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $patientId = 0;

    public $file = null;

    public string $category = 'photo';

    public string $takenOn = '';

    public string $description = '';

    public string $teeth = '';

    public function mount(int $patientId): void
    {
        $this->patientId = $patientId;
        $this->authorizeView();
    }

    public function upload(AuditLogger $audit): void
    {
        $this->authorizeView();
        abort_unless(auth()->user()?->can('clinical.edit'), 403);

        $this->resetErrorBag();

        $validated = $this->validate([
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
            'category' => ['required', Rule::enum(FileCategory::class)],
            'takenOn' => ['nullable', 'date', 'before_or_equal:today'],
            'description' => ['nullable', 'string', 'max:255'],
            'teeth' => ['nullable', 'regex:/^(\d{1,2}(,\s*\d{1,2})*)?$/'],
        ], [
            'file.mimes' => 'Sube una imagen (JPG, PNG o WebP) o un PDF.',
            'file.max' => 'El archivo supera 10 MB.',
        ]);

        $patient = Patient::query()->findOrFail($this->patientId);
        $path = $this->file->store('patients/'.$patient->id.'/files', 'local');

        $record = PatientFile::query()->create([
            'patient_id' => $patient->id,
            'category' => $validated['category'],
            'disk' => 'local',
            'path' => $path,
            'original_name' => mb_substr((string) $this->file->getClientOriginalName(), 0, 200),
            'mime' => (string) $this->file->getMimeType(),
            'size_bytes' => (int) $this->file->getSize(),
            'taken_on' => $validated['takenOn'] ?: null,
            'teeth' => $this->teethList($validated['teeth'] ?? ''),
            'description' => filled($validated['description'] ?? null) ? $validated['description'] : null,
            'uploaded_by' => auth()->id(),
        ]);

        $audit->log('patient_file.uploaded', $record, [], ['patient_id' => $patient->id, 'category' => $validated['category']]);

        $this->reset(['file', 'takenOn', 'description', 'teeth']);
        $this->category = 'photo';
        session()->flash('status', 'Archivo guardado en la ficha.');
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
        return [
            'files' => PatientFile::query()
                ->where('patient_id', $this->patientId)
                ->orderByDesc('taken_on')
                ->orderByDesc('id')
                ->limit(100)
                ->get(),
            'canUpload' => auth()->user()?->can('clinical.edit') ?? false,
            'categories' => FileCategory::cases(),
        ];
    }
}; ?>

<div class="space-y-4">
    @if (session('status'))
        <p class="rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif

    @if ($canUpload)
        <form wire:submit="upload" class="card grid gap-4 p-5 sm:grid-cols-2" novalidate enctype="multipart/form-data">
            <h2 class="sm:col-span-2 text-sm font-semibold uppercase tracking-wide text-mute">Subir archivo</h2>

            <div class="sm:col-span-2">
                <label for="gallery-file" class="field-label">Archivo (JPG, PNG, WebP o PDF; máximo 10 MB)</label>
                <input id="gallery-file" type="file" wire:model="file" accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf" class="field py-2">
                <div wire:loading wire:target="file" class="mt-1 text-sm text-mute" role="status">Cargando archivo…</div>
                @error('file')<p class="field-error" role="alert">{{ $message }}</p>@enderror
            </div>

            <x-select name="category" label="Tipo" wire:model="category" :placeholder="null">
                @foreach ($categories as $option)
                    <option value="{{ $option->value }}">{{ $option->label() }}</option>
                @endforeach
            </x-select>
            <x-input name="takenOn" type="date" label="Fecha de la imagen" wire:model="takenOn" />
            <x-input name="teeth" label="Piezas (opcional)" wire:model="teeth" hint="Números separados por coma, ej. 16, 17." />
            <x-input name="description" label="Descripción (opcional)" wire:model="description" maxlength="255" />

            <div class="sm:col-span-2 flex justify-end">
                <button type="submit" class="btn-primary" wire:loading.attr="disabled">Guardar en la ficha</button>
            </div>
        </form>
    @endif

    <section class="card p-5" aria-labelledby="gallery-title">
        <h2 id="gallery-title" class="mb-3 text-sm font-semibold uppercase tracking-wide text-mute">Archivos clínicos</h2>

        @if ($files->isEmpty())
            <x-empty-state icon="ph-images" title="Todavía no hay fotos ni radiografías">
                @if ($canUpload)
                    Sube fotos, radiografías o documentos del paciente con el formulario de arriba.
                @else
                    Aquí aparecerán las fotos y radiografías que subió el odontólogo.
                @endif
            </x-empty-state>
        @else
            <ul class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($files as $item)
                    <li class="rounded-lg border border-line p-3 text-sm">
                        <p class="font-semibold text-ink">{{ $item->category->label() }}</p>
                        <p class="truncate text-ink-2" title="{{ $item->original_name }}">{{ $item->original_name }}</p>
                        <p class="text-xs text-mute tabular-nums">{{ $item->taken_on?->format('d/m/Y') ?? 'Sin fecha' }} · {{ number_format($item->size_bytes / 1024, 0) }} KB</p>
                        @if ($item->teeth)
                            <p class="text-xs text-mute">Piezas: {{ implode(', ', $item->teeth) }}</p>
                        @endif
                        <a class="btn-outline mt-2 text-sm" href="{{ route('patients.files.download', [$patientId, $item->id]) }}">Descargar</a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>

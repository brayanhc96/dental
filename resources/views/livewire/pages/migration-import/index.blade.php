<?php

use App\Enums\ImportJobStatus;
use App\Models\ImportJob;
use App\Services\Import\PatientImportService;
use App\Support\ClinicClock;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

/**
 * Importación de pacientes desde Excel/CSV (réplica de migration_import de DentalPin, solo administrador).
 * Subir y validar → vista previa (conteos, muestra y advertencias) → confirmar e importar.
 */
new #[Layout('layouts.app')] class extends Component
{
    use WithFileUploads;

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $file = null;

    /** Trabajo en vista previa o recién terminado. */
    public ?int $jobId = null;

    public function upload(PatientImportService $service): void
    {
        abort_unless(auth()->user()?->can('migration_import.job.write'), 403);

        $this->validate([
            'file' => ['required', 'file', 'extensions:csv,txt,xlsx', 'max:5120'],
        ], [
            'file.required' => 'Elige un archivo Excel (.xlsx) o CSV.',
            'file.extensions' => 'El archivo debe ser Excel (.xlsx) o CSV.',
            'file.max' => 'El archivo no puede pesar más de 5 MB.',
        ]);

        $job = $service->upload($this->file, auth()->user());
        $service->preview($job);

        $this->file = null;
        $this->jobId = $job->id;
    }

    public function confirm(PatientImportService $service): void
    {
        abort_unless(auth()->user()?->can('migration_import.job.execute'), 403);

        $job = $this->currentJob();
        abort_if($job === null || $job->status !== ImportJobStatus::Validated, 404);

        $service->execute($job, auth()->user());

        $job->refresh();
        if ($job->status === ImportJobStatus::Completed) {
            session()->flash('status', $job->created_count === 1 ? 'Se importó 1 paciente.' : 'Se importaron '.$job->created_count.' pacientes.');
        }
    }

    public function cancel(PatientImportService $service): void
    {
        abort_unless(auth()->user()?->can('migration_import.job.write'), 403);

        $job = $this->currentJob();
        if ($job !== null && in_array($job->status, [ImportJobStatus::Uploaded, ImportJobStatus::Validated], true)) {
            $service->cancel($job);
        }

        $this->jobId = null;
    }

    public function show(int $id): void
    {
        $this->jobId = ImportJob::query()->findOrFail($id)->id;
    }

    public function startOver(): void
    {
        $this->jobId = null;
    }

    private function currentJob(): ?ImportJob
    {
        return $this->jobId === null ? null : ImportJob::query()->find($this->jobId);
    }

    public function with(): array
    {
        $user = auth()->user();

        return [
            'job' => $this->currentJob()?->loadMissing('creator:id,name'),
            'history' => ImportJob::query()->with('creator:id,name')->latest('id')->limit(10)->get(),
            'canWrite' => (bool) $user?->can('migration_import.job.write'),
            'canExecute' => (bool) $user?->can('migration_import.job.execute'),
            'maxRows' => PatientImportService::MAX_ROWS,
        ];
    }
}; ?>

<div>
    <x-page-header title="Importar pacientes" subtitle="Trae tu lista de pacientes desde Excel o CSV: primero revisas, luego confirmas." :back="route('settings.index')" />

    @if (session('status'))
        <p class="mb-4 rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif

    @if ($job === null)
        @if ($canWrite)
            <form wire:submit="upload" class="card mb-4 grid gap-3 p-4 sm:grid-cols-[1fr_auto] sm:items-end" aria-label="Subir archivo de pacientes" novalidate enctype="multipart/form-data">
                <div>
                    <label for="import-file" class="field-label">Archivo Excel (.xlsx) o CSV (máximo 5 MB y {{ $maxRows }} pacientes)</label>
                    <input id="import-file" type="file" wire:model="file" accept=".xlsx,.csv,text/csv,text/plain,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" class="field py-2">
                    <div wire:loading wire:target="file" class="mt-1 text-sm text-mute" role="status">Cargando archivo…</div>
                    @error('file')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="file,upload" data-testid="subir-validar">Subir y validar</button>
            </form>
        @endif

        <section class="card mb-4 p-4" aria-labelledby="formato-titulo">
            <h2 id="formato-titulo" class="text-sm font-semibold text-ink">Formato del archivo</h2>
            <p class="field-hint mt-2">
                Primera fila con los nombres de columna; solo se lee la primera hoja del Excel.
                Obligatorias: <strong>nombres</strong> y <strong>apellido paterno</strong>, más <strong>fecha de nacimiento</strong> (dd/mm/aaaa) salvo que el estado sea «prospecto».
            </p>
            <p class="field-hint mt-1">
                Opcionales: tipo de documento (DNI, CE, pasaporte o sin documento; si se deja vacío y el número tiene 8 dígitos se toma como DNI), documento, apellido materno, sexo (F/M), celular (9 dígitos), correo, dirección, distrito, ocupación, apoderado (obligatorio para menores de 18) y estado (activo o prospecto).
            </p>
            <p class="field-hint mt-1">
                Se aplican las mismas reglas que al registrar un paciente a mano. Las filas con errores y los documentos que ya existen se omiten y se listan para corregirlos.
                Guarda el DNI como texto en Excel para no perder los ceros iniciales.
            </p>
        </section>
    @else
        <section class="card mb-4 p-4" aria-labelledby="trabajo-titulo" data-testid="trabajo-importacion">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="min-w-0">
                    <h2 id="trabajo-titulo" class="truncate text-sm font-semibold text-ink">{{ $job->original_filename }}</h2>
                    <p class="text-xs text-mute">Subido el {{ ClinicClock::toLocal($job->created_at)->format('d/m/Y H:i') }}{{ $job->creator ? ' por '.$job->creator->name : '' }}</p>
                </div>
                <x-badge-status :status="$job->status" />
            </div>

            @if ($job->status === ImportJobStatus::Failed)
                <p class="mt-3 rounded-lg border border-danger bg-danger-50 px-4 py-3 text-sm text-danger" role="alert">{{ $job->error }}</p>
            @else
                <dl class="mt-4 grid grid-cols-2 gap-3 nav:grid-cols-4">
                    <div class="rounded-lg border border-line p-3">
                        <dt class="text-xs text-mute">Filas leídas</dt>
                        <dd class="text-xl font-bold tabular-nums text-ink" data-testid="filas-total">{{ $job->total_rows }}</dd>
                    </div>
                    <div class="rounded-lg border border-line p-3">
                        <dt class="text-xs text-mute">{{ $job->status === ImportJobStatus::Completed ? 'Importados' : 'Listos para importar' }}</dt>
                        <dd class="text-xl font-bold tabular-nums text-ok" data-testid="filas-validas">{{ $job->status === ImportJobStatus::Completed ? $job->created_count : $job->valid_rows }}</dd>
                    </div>
                    <div class="rounded-lg border border-line p-3">
                        <dt class="text-xs text-mute">Ya existen (se omiten)</dt>
                        <dd class="text-xl font-bold tabular-nums text-warn" data-testid="filas-duplicadas">{{ $job->duplicate_rows }}</dd>
                    </div>
                    <div class="rounded-lg border border-line p-3">
                        <dt class="text-xs text-mute">Con errores (se omiten)</dt>
                        <dd class="text-xl font-bold tabular-nums text-danger" data-testid="filas-error">{{ $job->error_rows }}</dd>
                    </div>
                </dl>
            @endif

            @if ($job->status === ImportJobStatus::Validated && ! empty($job->preview_sample))
                <h3 class="mt-5 text-xs font-semibold uppercase tracking-wide text-mute">Muestra (primeros {{ count($job->preview_sample) }})</h3>
                <div class="mt-2 overflow-x-auto">
                    <table class="w-full min-w-[640px] text-left text-sm" data-testid="muestra-importacion">
                        <caption class="sr-only">Muestra de pacientes a importar</caption>
                        <thead class="border-b border-line text-xs uppercase tracking-wide text-mute">
                            <tr>
                                <th scope="col" class="px-3 py-2 font-medium">Fila</th>
                                <th scope="col" class="px-3 py-2 font-medium">Paciente</th>
                                <th scope="col" class="px-3 py-2 font-medium">Documento</th>
                                <th scope="col" class="px-3 py-2 font-medium">Nacimiento</th>
                                <th scope="col" class="px-3 py-2 font-medium">Celular</th>
                                <th scope="col" class="px-3 py-2 font-medium">Estado</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($job->preview_sample as $row)
                                <tr class="border-b border-line last:border-0">
                                    <td class="px-3 py-2 tabular-nums text-mute">{{ $row['fila'] }}</td>
                                    <td class="px-3 py-2 text-ink">{{ $row['nombre'] }}</td>
                                    <td class="px-3 py-2 text-ink-2">{{ $row['documento'] }}</td>
                                    <td class="px-3 py-2 tabular-nums text-ink-2">{{ $row['nacimiento'] ?? '—' }}</td>
                                    <td class="px-3 py-2 tabular-nums text-ink-2">{{ $row['celular'] ?? '—' }}</td>
                                    <td class="px-3 py-2 text-ink-2">{{ $row['estado'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if (! empty($job->warnings))
                <div class="mt-5 rounded-lg border border-line px-4 py-3 text-sm" data-testid="advertencias-importacion">
                    <p class="font-semibold text-ink">Advertencias</p>
                    <ul class="mt-1 max-h-64 list-disc overflow-y-auto pl-5">
                        @foreach ($job->warnings as $warning)
                            <li class="{{ $warning['severity'] === 'error' ? 'text-danger' : 'text-ink-2' }}">Fila {{ $warning['row'] }}: {{ $warning['message'] }}</li>
                        @endforeach
                    </ul>
                    @if ($job->duplicate_rows + $job->error_rows > count($job->warnings))
                        <p class="mt-1 text-xs text-mute">Se muestran las primeras {{ count($job->warnings) }}.</p>
                    @endif
                </div>
            @endif

            <div class="mt-5 flex flex-wrap items-center gap-2">
                @if ($job->status === ImportJobStatus::Validated)
                    @if ($canExecute && $job->valid_rows > 0)
                        <p class="w-full text-sm text-warn" role="note">Esta acción no se puede deshacer. Revisa los datos antes de confirmar.</p>
                        <button type="button" class="btn-primary" wire:click="confirm" wire:loading.attr="disabled" wire:target="confirm" data-testid="confirmar-importacion">Confirmar e importar {{ $job->valid_rows }} {{ $job->valid_rows === 1 ? 'paciente' : 'pacientes' }}</button>
                    @elseif ($job->valid_rows === 0)
                        <p class="w-full text-sm text-mute">No hay pacientes nuevos para importar. Corrige el archivo y vuelve a subirlo.</p>
                    @endif
                    @if ($canWrite)
                        <button type="button" class="btn-outline" wire:click="cancel">Cancelar</button>
                    @endif
                @else
                    <button type="button" class="btn-outline" wire:click="startOver">Importar otro archivo</button>
                    @if ($job->status === ImportJobStatus::Completed)
                        <a href="{{ route('patients.index') }}" wire:navigate class="btn-ghost">Ver pacientes</a>
                    @endif
                @endif
            </div>
        </section>
    @endif

    <section class="card overflow-x-auto" aria-labelledby="historial-titulo">
        <h2 id="historial-titulo" class="px-4 pt-4 text-sm font-semibold text-ink">Importaciones recientes</h2>
        @if ($history->isEmpty())
            <p class="px-4 pb-4 pt-2 text-sm text-mute">Aún no hay importaciones.</p>
        @else
            <table class="mt-2 w-full min-w-[640px] text-left text-sm">
                <caption class="sr-only">Importaciones recientes</caption>
                <thead class="border-b border-line text-xs uppercase tracking-wide text-mute">
                    <tr>
                        <th scope="col" class="px-4 py-2 font-medium">Fecha</th>
                        <th scope="col" class="px-4 py-2 font-medium">Archivo</th>
                        <th scope="col" class="px-4 py-2 font-medium">Usuario</th>
                        <th scope="col" class="px-4 py-2 text-right font-medium">Importados</th>
                        <th scope="col" class="px-4 py-2 font-medium">Estado</th>
                        <th scope="col" class="px-4 py-2"><span class="sr-only">Acciones</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($history as $item)
                        <tr class="border-b border-line last:border-0">
                            <td class="px-4 py-2 tabular-nums text-ink-2">{{ ClinicClock::toLocal($item->created_at)->format('d/m/Y H:i') }}</td>
                            <td class="max-w-[16rem] truncate px-4 py-2 text-ink">{{ $item->original_filename }}</td>
                            <td class="px-4 py-2 text-ink-2">{{ $item->creator?->name ?? '—' }}</td>
                            <td class="px-4 py-2 text-right tabular-nums text-ink">{{ $item->created_count }}</td>
                            <td class="px-4 py-2"><x-badge-status :status="$item->status" /></td>
                            <td class="px-4 py-2 text-right"><button type="button" class="btn-ghost text-sm" wire:click="show({{ $item->id }})">Ver</button></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
</div>

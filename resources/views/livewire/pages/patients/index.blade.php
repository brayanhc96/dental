<?php

use App\Enums\PatientStatus;
use App\Models\Patient;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $status = '';

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatus(): void
    {
        $this->resetPage();
    }

    public function with(): array
    {
        $patients = Patient::query()
            ->when($this->search !== '', fn ($query) => $query->search($this->search))
            ->when($this->status !== '', fn ($query) => $query->where('status', $this->status))
            ->orderBy('paternal_surname')
            ->orderBy('first_names')
            ->paginate(25);

        return ['patients' => $patients];
    }
}; ?>

<div>
    <x-page-header title="Pacientes" subtitle="Directorio del consultorio.">
        <x-slot:actions>
            @can('create', App\Models\Patient::class)
                <a href="{{ route('patients.create') }}" wire:navigate class="btn-primary">Nuevo paciente</a>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <div class="mb-4 flex flex-wrap gap-2">
        <x-input name="search" label="Buscar" wire:model.live.debounce.300ms="search" placeholder="Nombre, DNI, HC o celular" class="min-w-[16rem]" />
        <x-select name="status" label="Estado" wire:model.live="status" placeholder="Todos">
            @foreach (PatientStatus::cases() as $option)
                <option value="{{ $option->value }}">{{ $option->label() }}</option>
            @endforeach
        </x-select>
    </div>

    @if ($patients->isEmpty())
        <div class="card">
            <x-empty-state icon="ph-users" title="No hay pacientes">
                @if ($search !== '' || $status !== '')
                    Prueba con otro nombre, DNI o estado.
                @else
                    Registra el primero para abrir su historia.
                @endif
            </x-empty-state>
        </div>
    @else
        <div class="card overflow-x-auto">
            <table class="w-full min-w-[720px] text-left text-sm">
                <thead class="border-b border-line text-xs uppercase tracking-wide text-mute">
                    <tr>
                        <th class="px-4 py-3 font-medium">Paciente</th>
                        <th class="px-4 py-3 font-medium">Documento</th>
                        <th class="px-4 py-3 font-medium">HC</th>
                        <th class="px-4 py-3 font-medium">Celular</th>
                        <th class="px-4 py-3 font-medium">Estado</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($patients as $patient)
                        <tr class="border-b border-line last:border-0">
                            <td class="px-4 py-3">
                                <a href="{{ route('patients.show', $patient) }}" wire:navigate class="font-medium text-ink hover:underline">{{ $patient->full_name }}</a>
                            </td>
                            <td class="px-4 py-3">{{ $patient->document_number ?: '—' }}</td>
                            <td class="px-4 py-3">{{ $patient->clinical_record_number }}</td>
                            <td class="px-4 py-3">{{ $patient->phone_e164 ?: '—' }}</td>
                            <td class="px-4 py-3"><x-badge-status :status="$patient->status" /></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $patients->links() }}</div>
    @endif
</div>

<?php

use App\Actions\Patients\ArchivePatient;
use App\Actions\Patients\UnarchivePatient;
use App\Models\Patient;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    public Patient $patient;

    public function mount(Patient $patient): void
    {
        $this->patient = $patient->load('medicalHistory');
    }

    public function archive(ArchivePatient $action): void
    {
        abort_unless(auth()->user()?->can('archive', $this->patient), 403);
        $this->patient = $action->execute($this->patient)->load('medicalHistory');
    }

    public function unarchive(UnarchivePatient $action): void
    {
        abort_unless(auth()->user()?->can('archive', $this->patient), 403);
        $this->patient = $action->execute($this->patient)->load('medicalHistory');
    }
}; ?>

<div>
    <x-page-header :title="$patient->full_name" :subtitle="$patient->clinical_record_number" :back="route('patients.index')">
        <x-slot:actions>
            @can('viewClinical', $patient)
                <a href="{{ route('patients.clinical', $patient) }}" wire:navigate class="btn-outline">Historia clínica</a>
                <a href="{{ route('patients.odontogram', $patient) }}" wire:navigate class="btn-outline">Odontograma</a>
            @endcan
            @can('registerPayment', $patient)
                <a href="{{ route('patients.payment', $patient) }}" wire:navigate class="btn-primary">Registrar cobro</a>
            @endcan
            @can('issue-prescription', $patient)
                <a href="{{ route('patients.prescription.pdf', $patient) }}" class="btn-outline">Descargar receta</a>
            @endcan
            @can('issue-consent', $patient)
                <a href="{{ route('patients.consent.pdf', $patient) }}" class="btn-outline">Descargar consentimiento</a>
            @endcan
            @can('update', $patient)
                <a href="{{ route('patients.edit', $patient) }}" wire:navigate class="btn-outline">Editar</a>
            @endcan
            @can('archive', $patient)
                @if ($patient->status === App\Enums\PatientStatus::Archived)
                    <button type="button" wire:click="unarchive" class="btn-outline">Reactivar</button>
                @else
                    <button type="button" wire:click="archive" class="btn-outline">Archivar</button>
                @endif
            @endcan
        </x-slot:actions>
    </x-page-header>

    <div class="mb-4"><x-badge-status :status="$patient->status" /></div>

    @php($alerts = $patient->medicalAlerts())
    @if ($alerts !== [])
        <div class="mb-4 rounded-lg border border-warn/30 bg-warn-50 px-4 py-3 text-sm text-ink" role="status">
            <p class="font-semibold">Alertas médicas</p>
            <ul class="mt-1 list-disc pl-5">
                @foreach ($alerts as $alert)
                    <li>{{ $alert }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="grid gap-4 lg:grid-cols-2">
        <section class="card p-5">
            <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-mute">Datos</h2>
            <dl class="space-y-2 text-sm">
                <div class="flex justify-between gap-4"><dt class="text-mute">Documento</dt><dd>{{ $patient->document_type->label() }} {{ $patient->document_number }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-mute">Nacimiento</dt><dd>{{ $patient->birth_date?->format('d/m/Y') ?? '—' }} @if ($patient->age !== null) ({{ $patient->age }} años) @endif</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-mute">Celular</dt><dd>{{ $patient->phone_e164 ?: '—' }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-mute">Correo</dt><dd>{{ $patient->email ?: '—' }}</dd></div>
                @if ($patient->guardian_name)
                    <div class="flex justify-between gap-4"><dt class="text-mute">Apoderado</dt><dd>{{ $patient->guardian_name }}</dd></div>
                @endif
            </dl>
        </section>

        <section class="card p-5">
            <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-mute">Anamnesis</h2>
            @can('viewClinical', $patient)
                @php($history = $patient->medicalHistory)
                <dl class="space-y-2 text-sm">
                    <div><dt class="text-mute">Alergias</dt><dd>{{ $history?->has_allergies ? ($history->allergies ?: 'Sí') : 'No registradas' }}</dd></div>
                    <div><dt class="text-mute">Medicación</dt><dd>{{ $history?->current_medications ?: '—' }}</dd></div>
                    <div><dt class="text-mute">Motivo de consulta</dt><dd>{{ $history?->reason_for_visit ?: '—' }}</dd></div>
                </dl>
            @else
                <p class="text-sm text-mute">No tienes permiso para ver la anamnesis completa. Las alertas de arriba sí se muestran.</p>
            @endcan
        </section>
    </div>
</div>

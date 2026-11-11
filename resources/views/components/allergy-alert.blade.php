@props(['patient'])

@php
    $allergyList = auth()->user()?->can('viewAlerts', $patient) ? $patient->allergyAlerts() : [];
@endphp

@if ($allergyList !== [])
    <div {{ $attributes->class('mb-4 flex flex-wrap items-center gap-2 rounded-lg border border-danger/40 bg-danger-50 px-4 py-2 text-sm text-danger') }} role="alert" data-allergy-alert>
        <strong class="font-semibold">Alergias:</strong>
        <span>{{ implode(', ', $allergyList) }}</span>
    </div>
@endif

<x-app-layout>
    <x-page-header title="Check-in por QR" subtitle="Muestra este código en recepción. Válido solo el día de la cita.">
        <x-slot:actions>
            <a href="{{ route('appointments.index') }}" class="btn-secondary">Volver a la agenda</a>
        </x-slot:actions>
    </x-page-header>

    <section class="card mx-auto max-w-md p-6 text-center">
        <p class="font-medium">{{ $appointment->patient?->full_name }}</p>
        <p class="mb-4 text-sm text-mute">
            {{ \App\Support\ClinicClock::toLocal($appointment->starts_at)->format('d/m/Y H:i') }}
            @if ($appointment->dentist) · {{ $appointment->dentist->name }} @endif
        </p>

        @if ($svg)
            <div class="mx-auto w-[220px] bg-white p-2" role="img" aria-label="Código QR de check-in">{!! $svg !!}</div>
        @else
            {{-- Sin librería QR instalada: se ofrece el enlace firmado para copiar o abrir. --}}
            <p class="mb-2 text-sm text-mute">El generador de QR aún no está instalado. Usa este enlace firmado:</p>
        @endif

        <input type="text" readonly value="{{ $url }}" class="mt-4 w-full rounded border border-line bg-card px-2 py-1 text-xs"
               onfocus="this.select()" aria-label="Enlace de check-in">
    </section>
</x-app-layout>

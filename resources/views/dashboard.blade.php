@php($now = App\Support\ClinicClock::now()->locale('es'))

<x-app-layout>
    <x-page-header :title="'Hola, '.Str::before(auth()->user()->name, ' ')" :subtitle="Str::ucfirst($now->isoFormat('dddd, D [de] MMMM'))" />

    <div class="card">
        <x-empty-state icon="ph-tooth" title="Tu consultorio está listo para empezar">
            Aquí verás las citas de hoy, los pacientes por contactar y los tratamientos pendientes a medida que se activen los módulos.
        </x-empty-state>
    </div>
</x-app-layout>

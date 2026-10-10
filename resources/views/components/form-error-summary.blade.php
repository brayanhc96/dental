{{-- Resumen arriba del formulario (spec §4.5.2). El foco al primer error lo pone resources/js/app.js tras enviar. --}}
@if ($errors->any())
    <div role="alert"
         {{ $attributes->class('mb-5 rounded-lg border border-danger bg-danger-50 px-4 py-3 text-sm text-danger') }}>
        <p class="font-semibold">Revisa {{ $errors->count() === 1 ? 'el campo marcado' : $errors->count().' campos marcados' }}</p>
        <ul class="mt-1 list-disc pl-5">
            @foreach ($errors->messages() as $field => $messages)
                <li><a href="#{{ $field }}" class="underline underline-offset-2">{{ $messages[0] }}</a></li>
            @endforeach
        </ul>
    </div>
@endif

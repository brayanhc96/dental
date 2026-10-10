@props(['name', 'label' => null, 'hint' => null, 'placeholder' => 'Elige una opción'])
@php($id = $attributes->get('id', $name))

<x-input :name="$name" :label="$label" :hint="$hint" :id="$id">
    <x-slot:field>
        <select id="{{ $id }}" {{ $attributes->except('id')->class('field pr-9') }} @error($name) aria-invalid="true" aria-describedby="{{ $id }}-error" @enderror>
            @if ($placeholder)<option value="">{{ $placeholder }}</option>@endif
            {{ $slot }}
        </select>
    </x-slot:field>
</x-input>

@props(['name', 'label' => null, 'hint' => null, 'rows' => 3])
@php($id = $attributes->get('id', $name))

<x-input :name="$name" :label="$label" :hint="$hint" :id="$id">
    <x-slot:field>
        <textarea id="{{ $id }}" rows="{{ $rows }}" {{ $attributes->except('id')->class('field') }} @error($name) aria-invalid="true" aria-describedby="{{ $id }}-error" @enderror></textarea>
    </x-slot:field>
</x-input>

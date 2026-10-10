{{-- <x-input name="form.email" label="Correo" type="email" wire:model.blur="form.email" /> — name = clave del error. --}}
@props(['name', 'label' => null, 'hint' => null, 'type' => 'text'])
@php($id = $attributes->get('id', $name))

<div>
    @if ($label)<label for="{{ $id }}" class="field-label">{{ $label }}</label>@endif
    @isset($field)
        {{ $field }}
    @else
        <input id="{{ $id }}" type="{{ $type }}" {{ $attributes->except('id')->class('field') }}
               @error($name) aria-invalid="true" aria-describedby="{{ $id }}-error" @enderror>
    @endisset
    @if ($hint)<p class="field-hint">{{ $hint }}</p>@endif
    <x-field-error :name="$name" :id="$id.'-error'" />
</div>

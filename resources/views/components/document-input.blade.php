{{-- Tipo + número de documento. $type = propiedad Livewire del tipo (dni|ce|passport|none). --}}
@props(['name', 'type', 'label' => 'Documento de identidad', 'hint' => null])
@php($id = $attributes->get('id', $name))

<x-input :name="$name" :label="$label" :hint="$hint" :id="$id">
    <x-slot:field>
        <div class="flex gap-2">
            <select wire:model.live="{{ $type }}" aria-label="Tipo de documento" class="field w-[132px] shrink-0 pr-8">
                <option value="dni">DNI</option>
                <option value="ce">Carné de ext.</option>
                <option value="passport">Pasaporte</option>
                <option value="none">Sin documento</option>
            </select>
            <input id="{{ $id }}" type="text" autocomplete="off" {{ $attributes->except('id')->class('field num uppercase') }}
                   @error($name) aria-invalid="true" aria-describedby="{{ $id }}-error" @enderror>
        </div>
    </x-slot:field>
</x-input>

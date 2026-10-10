@props(['name', 'label' => null, 'hint' => null])
@php($id = $attributes->get('id', $name))

<x-input :name="$name" :label="$label" :hint="$hint" :id="$id">
    <x-slot:field>
        <div class="relative">
            <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-sm text-mute">S/</span>
            <input id="{{ $id }}" type="text" inputmode="decimal" autocomplete="off" placeholder="0.00"
                   {{ $attributes->except('id')->class('field num pl-9 text-right') }} @error($name) aria-invalid="true" aria-describedby="{{ $id }}-error" @enderror>
        </div>
    </x-slot:field>
</x-input>

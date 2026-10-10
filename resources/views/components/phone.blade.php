{{-- Celular con país (+51 por defecto). $country = propiedad Livewire del código de país, p. ej. "form.phone_country". --}}
@props(['name', 'country', 'label' => 'Celular', 'hint' => null])
@php($id = $attributes->get('id', $name))

<x-input :name="$name" :label="$label" :hint="$hint" :id="$id">
    <x-slot:field>
        <div class="flex gap-2">
            <select wire:model="{{ $country }}" aria-label="País" class="field w-[104px] shrink-0 pr-8">
                @foreach (['51' => 'PE +51', '56' => 'CL +56', '57' => 'CO +57', '593' => 'EC +593', '591' => 'BO +591', '54' => 'AR +54', '58' => 'VE +58', '1' => 'EE. UU. +1', '34' => 'ES +34'] as $code => $text)
                    <option value="{{ $code }}">{{ $text }}</option>
                @endforeach
            </select>
            <input id="{{ $id }}" type="tel" inputmode="tel" autocomplete="tel-national" placeholder="987 654 321"
                   {{ $attributes->except('id')->class('field num') }} @error($name) aria-invalid="true" aria-describedby="{{ $id }}-error" @enderror>
        </div>
    </x-slot:field>
</x-input>

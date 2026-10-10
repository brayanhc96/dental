@props(['name', 'id' => null])

@error($name)
    <p id="{{ $id ?? $name.'-error' }}" class="field-error">{{ $message }}</p>
@enderror

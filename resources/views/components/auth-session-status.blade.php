@props(['status'])

@if ($status)
    <div {{ $attributes->merge(['class' => 'rounded-md bg-ok-50 px-3 py-2 text-sm font-medium text-ok']) }}>
        {{ $status }}
    </div>
@endif

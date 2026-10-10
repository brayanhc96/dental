@props(['icon' => 'ph-tray', 'title'])

<div {{ $attributes->class('flex flex-col items-center px-6 py-12 text-center') }}>
    <i class="ph-duotone {{ $icon }} mb-3 text-4xl text-accent" aria-hidden="true"></i>
    <p class="font-display text-base font-bold text-ink">{{ $title }}</p>
    @if ($slot->isNotEmpty())
        <p class="mt-1 max-w-sm text-sm text-mute">{{ $slot }}</p>
    @endif
    @isset($actions)
        <div class="mt-4 flex flex-wrap justify-center gap-2">{{ $actions }}</div>
    @endisset
</div>

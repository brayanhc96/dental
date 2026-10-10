@props(['title', 'subtitle' => null, 'back' => null])

<header class="mb-6 flex flex-wrap items-end justify-between gap-4">
    <div class="min-w-0">
        @if ($back)
            <a href="{{ $back }}" wire:navigate class="mb-1 inline-flex items-center gap-1 text-xs text-mute hover:text-ink">
                <i class="ph-duotone ph-arrow-left" aria-hidden="true"></i> Atrás
            </a>
        @endif
        <h1 class="text-[26px] font-extrabold leading-tight tracking-tight text-ink nav:text-[32px]">{{ $title }}</h1>
        @if ($subtitle)
            <p class="mt-1 text-[13px] text-mute">{{ $subtitle }}</p>
        @endif
    </div>
    @isset($actions)
        <div class="flex flex-wrap gap-2">{{ $actions }}</div>
    @endisset
</header>

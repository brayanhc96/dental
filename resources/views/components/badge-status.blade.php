{{-- $status: enum con label() y color() (ok, warn, danger, info, accent, mute). --}}
@props(['status'])

<span {{ $attributes->class([
    'inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap',
    match ($status->color()) {
        'ok' => 'bg-ok-50 text-ok', 'warn' => 'bg-warn-50 text-warn', 'danger' => 'bg-danger-50 text-danger',
        'info' => 'bg-info-50 text-info', 'accent' => 'bg-accent-50 text-accent', default => 'bg-line text-ink-2',
    },
]) }}>{{ $status->label() }}</span>

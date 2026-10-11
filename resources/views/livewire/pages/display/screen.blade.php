<?php

use App\Enums\AppointmentStatus;
use App\Models\Clinic;
use App\Models\DisplayMediaItem;
use App\Models\DisplayScreen;
use App\Models\QueueCall;
use App\Services\WaitingRoomService;
use App\Support\TvDisplayName;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.tv')] class extends Component
{
    public DisplayScreen $screen;

    public int $latestCallId = 0;

    public function mount(string $code): void
    {
        $resolved = request()->attributes->get('displayScreen');
        if (! $resolved instanceof DisplayScreen) {
            abort(404);
        }

        $this->screen = $resolved->load('rooms');
        $this->syncLatestCall();
    }

    public function refreshTv(): void
    {
        $this->syncLatestCall();
    }

    public function with(): array
    {
        $waiting = app(WaitingRoomService::class);
        $latest = $waiting->latestCallForScreen($this->screen);
        $history = $waiting->recentCallsForScreen($this->screen, 5);
        $statusCounts = $waiting->statusCountsForScreen($this->screen);

        $roomBlocks = $this->screen->rooms->sortBy('sort_order')->map(function ($room) use ($waiting) {
            $appointments = $waiting->todayAppointmentsForRoom($room);
            $featured = $appointments->first(fn ($a) => $a->status === AppointmentStatus::InChair)
                ?? $appointments->first(fn ($a) => $a->status === AppointmentStatus::Waiting)
                ?? $appointments->first();

            return [
                'room' => $room,
                'appointments' => $appointments,
                'specialty' => $featured?->service?->name ?? 'Odontología',
                'dentist' => $featured?->dentist,
            ];
        });

        $media = DisplayMediaItem::query()
            ->withoutGlobalScope('clinic')
            ->where('clinic_id', $this->screen->clinic_id)
            ->where('is_active', true)
            ->where(function ($q): void {
                $q->whereNull('display_screen_id')
                    ->orWhere('display_screen_id', $this->screen->id);
            })
            ->orderBy('sort_order')
            ->get();

        $clinic = Clinic::query()->find($this->screen->clinic_id);

        $mediaPayload = $media->map(fn (DisplayMediaItem $item) => [
            'kind' => $item->kind->value,
            'url' => $item->playbackUrl(),
            'seconds' => $item->carouselSeconds(),
        ])->filter(fn (array $row) => filled($row['url']))->values();

        return [
            'clinicName' => mb_strtoupper($clinic?->trade_name ?? config('app.name')),
            'latest' => $latest,
            'history' => $history,
            'statusCounts' => $statusCounts,
            'roomBlocks' => $roomBlocks,
            'mediaPayload' => $mediaPayload,
            'voiceText' => $latest ? TvDisplayName::callAnnouncement($latest->patient, $latest->room->short_code) : '',
            'voiceEnabled' => $this->screen->voice_enabled,
            'footerText' => $this->screen->footer_text ?: 'Agenda tu cita en www.consultorio.test',
        ];
    }

    private function syncLatestCall(): void
    {
        $id = (int) (QueueCall::query()
            ->whereIn('room_id', $this->screen->rooms->pluck('id'))
            ->max('id') ?? 0);

        $this->latestCallId = $id;
    }
}; ?>

<div
    class="h-dvh max-h-dvh w-full flex flex-col overflow-hidden bg-[var(--bg,#EEF1F6)] px-6 py-4 gap-3 text-ink"
    wire:poll.5s="refreshTv"
    x-data="tvDisplay({
        latestCallId: @js($latestCallId),
        voiceText: @js($voiceText),
        voiceEnabled: @js($voiceEnabled),
        latestLabel: @js($latest ? TvDisplayName::patient($latest->patient) : ''),
        latestRoom: @js($latest?->room?->short_code ?? ''),
    })"
    x-init="init()"
>
    <audio x-ref="bell" preload="auto" class="hidden">
        <source src="{{ asset('sounds/queue-bell.mp3') }}" type="audio/mpeg">
    </audio>

    <header class="flex items-center justify-between shrink-0 gap-4">
        <div class="flex items-center gap-4 min-w-0">
            <x-application-logo class="size-14 shrink-0" />
            <div class="min-w-0">
                <p class="text-xl font-display font-extrabold text-accent uppercase tracking-wide truncate">{{ $clinicName }}</p>
                <p class="text-base text-muted font-medium truncate">/ {{ $screen->name }}</p>
            </div>
        </div>
        <div class="flex items-center gap-4 shrink-0">
            <button type="button" class="rounded-lg border border-line bg-card px-3 py-2 text-xs font-semibold text-muted hover:text-ink" @click="toggleFullscreen()" title="Pantalla completa">
                Pantalla completa
            </button>
            <div class="text-right">
                <p class="text-5xl font-bold tabular-nums text-accent leading-none" x-text="clockTime"></p>
                <p class="text-sm text-muted capitalize mt-1" x-text="clockDate"></p>
            </div>
        </div>
    </header>

    <div class="grid grid-cols-[minmax(0,13fr)_minmax(0,7fr)] gap-4 flex-1 min-h-0">
        <div class="flex flex-col min-h-0 gap-3">
            <div
                class="relative w-full rounded-2xl border border-line/70 bg-card overflow-hidden shadow-sm aspect-video shrink-0"
                x-ref="mediaPanel"
                :class="{ 'opacity-50': dimMedia }"
            >
                @if ($mediaPayload->isEmpty())
                    <div class="absolute inset-0 flex items-center justify-center bg-surface">
                        <x-application-logo class="size-40 opacity-15" />
                    </div>
                @else
                    <div
                        class="absolute inset-0"
                        x-data="tvCarousel(@js($mediaPayload))"
                        x-init="start()"
                    >
                        <template x-for="(item, i) in items" :key="i">
                            <div x-show="index === i" x-cloak class="absolute inset-0 bg-black">
                                <template x-if="item.kind === 'youtube' || item.kind === 'embed'">
                                    <iframe :src="item.url" class="w-full h-full" allow="autoplay; encrypted-media" title="Contenido"></iframe>
                                </template>
                                <template x-if="item.kind === 'video'">
                                    <video x-ref="carouselVideo" :src="item.url" class="w-full h-full object-cover" autoplay muted loop playsinline></video>
                                </template>
                                <template x-if="item.kind === 'image'">
                                    <img :src="item.url" alt="" class="w-full h-full object-cover">
                                </template>
                            </div>
                        </template>
                    </div>
                @endif
            </div>

            <section class="flex-1 min-h-0 flex flex-col">
                <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                    <p class="text-xs font-bold uppercase tracking-widest text-accent">Consultorios y pacientes</p>
                    <div class="flex flex-wrap items-center gap-2 text-[11px] font-bold uppercase">
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-ok/15 text-ok px-2.5 py-1">
                            En atención <span class="tabular-nums">{{ $statusCounts['in_chair'] }}</span>
                        </span>
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-warn/15 text-warn px-2.5 py-1">
                            En espera <span class="tabular-nums">{{ $statusCounts['waiting'] }}</span>
                        </span>
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-accent/15 text-accent px-2.5 py-1">
                            Citado <span class="tabular-nums">{{ $statusCounts['citado'] }}</span>
                        </span>
                    </div>
                </div>
                <div class="grid grid-cols-3 gap-2 flex-1 min-h-0 overflow-hidden">
                    @foreach ($roomBlocks as $block)
                        <div wire:key="room-{{ $block['room']->id }}" class="rounded-xl bg-card border border-line/60 overflow-hidden flex flex-col min-h-0">
                            <div class="bg-surface px-2.5 py-1.5 border-b border-line/50 shrink-0">
                                <div class="flex items-center gap-1.5">
                                    <span class="font-mono text-[10px] font-bold bg-accent text-white rounded px-1">{{ $block['room']->short_code }}</span>
                                    <span class="text-[9px] font-bold uppercase text-muted truncate">{{ $block['specialty'] }}</span>
                                </div>
                            </div>
                            <ul class="text-[11px] divide-y divide-line/40 overflow-hidden flex-1">
                                @foreach ($block['appointments']->take(6) as $appointment)
                                    @php $tone = WaitingRoomService::tvStatusColor($appointment->status); @endphp
                                    <li wire:key="ra-{{ $appointment->id }}" class="flex items-center gap-1.5 px-2 py-1">
                                        <span class="tabular-nums text-muted w-9 text-[10px]">{{ fmt_time($appointment->starts_at) }}</span>
                                        <span class="flex-1 truncate font-semibold">{{ TvDisplayName::patient($appointment->patient) }}</span>
                                        <span @class([
                                            'shrink-0 rounded-full px-1 py-0.5 text-[8px] font-bold uppercase',
                                            'bg-ok/15 text-ok' => $tone === 'ok',
                                            'bg-warn/15 text-warn' => $tone === 'warn',
                                            'bg-accent/15 text-accent' => $tone === 'accent',
                                        ])>{{ WaitingRoomService::tvStatusLabel($appointment->status) }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                </div>
            </section>
        </div>

        <aside class="flex flex-col min-h-0 gap-3">
            <section class="shrink-0">
                <p class="text-[11px] font-bold uppercase tracking-widest text-warn mb-2 flex items-center gap-2">
                    <span class="size-2 rounded-full bg-warn"></span> Último llamado
                </p>
                <div
                    x-ref="callBanner"
                    class="rounded-2xl bg-accent text-white p-5 min-h-[160px] flex flex-col justify-center shadow-md"
                    wire:key="latest-call-{{ $latest?->id ?? 0 }}"
                >
                    @if ($latest)
                        <div class="flex items-start gap-4">
                            <span class="rounded-xl bg-white text-accent font-black text-2xl px-4 py-3 shrink-0">{{ $latest->room->short_code }}</span>
                            <div class="min-w-0 flex-1">
                                <p data-tv-patient class="text-3xl font-black uppercase leading-tight truncate">{{ TvDisplayName::patient($latest->patient) }}</p>
                                <span data-tv-room class="hidden">{{ $latest->room->short_code }}</span>
                                <p class="text-sm opacity-90 mt-2 truncate">{{ TvDisplayName::professional($latest->dentist) }}</p>
                                <p class="text-lg font-bold tabular-nums mt-2">{{ fmt_time($latest->called_at) }}</p>
                            </div>
                        </div>
                    @else
                        <p class="text-lg opacity-90 text-center">Sin llamados hoy</p>
                    @endif
                </div>
            </section>

            <section class="flex-1 min-h-0 flex flex-col">
                <p class="text-[11px] font-bold uppercase tracking-widest text-muted mb-2">Historial de llamados</p>
                <ul class="space-y-2 overflow-hidden flex-1">
                    @foreach ($history as $call)
                        <li wire:key="hist-{{ $call->id }}" class="rounded-xl bg-card border border-line/60 px-3 py-2.5 flex items-center gap-2">
                            <span class="font-mono font-bold text-accent text-xs bg-accent/10 rounded px-1.5 py-0.5 shrink-0">{{ $call->room->short_code }}</span>
                            <div class="min-w-0 flex-1">
                                <p class="font-bold text-sm truncate">{{ TvDisplayName::patient($call->patient) }}</p>
                                <p class="text-[10px] text-muted truncate">{{ fmt_time($call->called_at) }}</p>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        </aside>
    </div>

    <footer class="shrink-0 rounded-xl bg-accent text-white text-center py-3.5 text-lg font-semibold tracking-wide">
        {{ $footerText }}
    </footer>

    <div
        x-show="showCallOverlay"
        x-cloak
        x-transition.opacity.duration.300ms
        class="fixed inset-0 z-50 flex items-center justify-center bg-accent/95 p-8"
        style="display: none;"
    >
        <div class="text-center text-white max-w-4xl">
            <p class="text-2xl font-bold uppercase tracking-widest opacity-90 mb-4">Paciente llamado</p>
            <p class="text-6xl font-black uppercase mb-6" x-text="overlayName"></p>
            <p class="text-4xl font-bold">Consultorio <span x-text="overlayRoom"></span></p>
        </div>
    </div>
</div>

@script
<script>
    Alpine.data('tvCarousel', (items) => ({
        items,
        index: 0,
        timer: null,
        start() {
            if (!this.items.length) return;
            this.schedule();
        },
        schedule() {
            clearTimeout(this.timer);
            const current = this.items[this.index];
            const ms = (current?.seconds ?? 12) * 1000;
            this.timer = setTimeout(() => {
                this.index = (this.index + 1) % this.items.length;
                this.schedule();
            }, ms);
        },
    }));

    Alpine.data('tvDisplay', (config) => ({
        latestCallId: config.latestCallId,
        voiceText: config.voiceText,
        voiceEnabled: config.voiceEnabled,
        dimMedia: false,
        showCallOverlay: false,
        overlayName: config.latestLabel,
        overlayRoom: config.latestRoom,
        clockTime: '',
        clockDate: '',
        init() {
            this.tickClock();
            setInterval(() => this.tickClock(), 1000);
            this.$watch('$wire.latestCallId', (id) => {
                if (id > this.latestCallId) {
                    setTimeout(() => this.onNewCall(), 50);
                }
                this.latestCallId = id;
            });
        },
        tickClock() {
            const now = new Date();
            this.clockTime = now.toLocaleTimeString('es-PE', { hour: '2-digit', minute: '2-digit', hour12: false });
            this.clockDate = now.toLocaleDateString('es-PE', { weekday: 'long', day: 'numeric', month: 'long' });
        },
        toggleFullscreen() {
            if (!document.fullscreenElement) {
                document.documentElement.requestFullscreen?.();
            } else {
                document.exitFullscreen?.();
            }
        },
        duckVideos(level) {
            this.$root.querySelectorAll('video').forEach((video) => {
                video.volume = level;
            });
        },
        playDingTone() {
            try {
                const ctx = new (window.AudioContext || window.webkitAudioContext)();
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.frequency.value = 880;
                gain.gain.setValueAtTime(0.15, ctx.currentTime);
                gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.4);
                osc.start(ctx.currentTime);
                osc.stop(ctx.currentTime + 0.4);
            } catch (_) {}
        },
        onNewCall() {
            const banner = this.$refs.callBanner;
            this.overlayName = banner?.querySelector('[data-tv-patient]')?.textContent?.trim() ?? this.overlayName;
            this.overlayRoom = banner?.querySelector('[data-tv-room]')?.textContent?.trim() ?? this.overlayRoom;
            this.showCallOverlay = true;
            this.dimMedia = true;
            this.duckVideos(0.05);
            const bell = this.$refs.bell;
            if (bell) {
                bell.currentTime = 0;
                bell.play().catch(() => this.playDingTone());
            } else {
                this.playDingTone();
            }
            if (this.voiceEnabled && this.$wire.voiceText && window.speechSynthesis) {
                const utter = new SpeechSynthesisUtterance(this.$wire.voiceText);
                utter.lang = 'es-PE';
                window.speechSynthesis.cancel();
                window.speechSynthesis.speak(utter);
            }
            this.$refs.callBanner?.classList.add('tv-call-pulse');
            setTimeout(() => {
                this.showCallOverlay = false;
                this.dimMedia = false;
                this.duckVideos(1);
                this.$refs.callBanner?.classList.remove('tv-call-pulse');
            }, 8000);
        },
    }));
</script>
@endscript

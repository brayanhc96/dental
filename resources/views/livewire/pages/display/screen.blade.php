<?php

use App\Enums\AppointmentStatus;
use App\Models\Clinic;
use App\Models\DisplayMediaItem;
use App\Models\DisplayScreen;
use App\Models\QueueCall;
use App\Services\WaitingRoomService;
use App\Support\ClinicClock;
use App\Support\TvDisplayName;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.tv')] class extends Component
{
    public DisplayScreen $screen;

    public int $pollSeconds = 4;

    public int $latestCallId = 0;

    public string $accessToken = '';

    public function mount(string $code): void
    {
        $resolved = request()->attributes->get('displayScreen');
        if (! $resolved instanceof DisplayScreen) {
            abort(404);
        }

        $this->screen = $resolved->load('rooms');
        $this->pollSeconds = max(3, min(5, (int) $this->screen->poll_interval_seconds));
        $this->accessToken = (string) request()->query('token', '');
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
        $waitingCount = $waiting->waitingCountForScreen($this->screen);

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
            ->where('is_active', true)
            ->where(function ($q): void {
                $q->whereNull('display_screen_id')
                    ->orWhere('display_screen_id', $this->screen->id);
            })
            ->orderBy('sort_order')
            ->get();

        $clinic = Clinic::query()->find($this->screen->clinic_id);

        return [
            'clinicName' => $clinic?->trade_name ?? config('app.name'),
            'latest' => $latest,
            'history' => $history,
            'waitingCount' => $waitingCount,
            'roomBlocks' => $roomBlocks,
            'media' => $media,
            'voiceText' => $latest ? TvDisplayName::callAnnouncement($latest->patient, $latest->room->short_code) : '',
            'voiceEnabled' => $this->screen->voice_enabled,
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
    class="h-dvh w-full p-5 flex flex-col gap-4 text-[15px]"
    wire:poll.{{ $pollSeconds }}s="refreshTv"
    x-data="tvDisplay({
        latestCallId: @js($latestCallId),
        voiceText: @js($voiceText),
        voiceEnabled: @js($voiceEnabled),
    })"
    x-init="init()"
    @tv-call-pulse.window="onNewCall($event.detail)"
>
    <audio x-ref="bell" preload="auto" class="hidden">
        <source src="{{ asset('sounds/queue-bell.mp3') }}" type="audio/mpeg">
    </audio>

    <header class="flex items-start justify-between gap-4 shrink-0">
        <div class="flex items-center gap-3">
            <x-application-logo class="size-12" />
            <div>
                <p class="text-2xl font-display font-extrabold text-accent uppercase tracking-tight">{{ $clinicName }}</p>
                <p class="text-sm text-muted">{{ $screen->name }}</p>
            </div>
        </div>
        <div class="text-right">
            <p class="text-4xl font-bold tabular-nums text-accent" x-text="clockTime"></p>
            <p class="text-sm text-muted capitalize" x-text="clockDate"></p>
        </div>
    </header>

    <div class="grid grid-cols-12 gap-4 flex-1 min-h-0">
        <div class="col-span-7 flex flex-col gap-4 min-h-0">
            <section>
                <p class="text-xs font-bold uppercase tracking-widest text-warn mb-2 flex items-center gap-2">
                    <span class="size-2 rounded-full bg-warn"></span> Último llamado
                </p>
                <div
                    x-ref="callBanner"
                    @class([
                        'rounded-2xl bg-accent text-white p-6 flex items-center gap-6 min-h-[140px]',
                        'tv-call-pulse' => $latest && $latest->id === $latestCallId,
                    ])
                    wire:key="latest-call-{{ $latest?->id ?? 0 }}"
                >
                    @if ($latest)
                        <div class="rounded-xl bg-white text-accent font-black text-3xl px-5 py-4 shrink-0">
                            {{ $latest->room->short_code }}
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="text-4xl font-black uppercase truncate">{{ TvDisplayName::patient($latest->patient) }}</p>
                            <p class="text-lg opacity-90 mt-1">{{ TvDisplayName::professional($latest->dentist) }}</p>
                        </div>
                        <div class="text-right shrink-0">
                            <p class="text-2xl font-bold tabular-nums">{{ fmt_time($latest->called_at) }}</p>
                            <p class="text-sm opacity-80">{{ $latest->called_at->diffForHumans(short: true) }}</p>
                        </div>
                    @else
                        <p class="text-xl opacity-80">Aún no hay llamados hoy.</p>
                    @endif
                </div>
            </section>

            <section class="flex-1 min-h-0">
                <p class="text-xs font-bold uppercase tracking-widest text-muted mb-2">Historial de llamados</p>
                <div class="grid grid-cols-2 gap-2">
                    @foreach ($history as $call)
                        <div wire:key="hist-{{ $call->id }}" class="rounded-xl bg-card border border-line/60 px-3 py-2 flex items-center gap-2 text-sm">
                            <span class="font-mono font-bold text-accent text-xs bg-accent/10 rounded px-1.5 py-0.5">{{ $call->room->short_code }}</span>
                            <div class="min-w-0 flex-1">
                                <p class="font-semibold truncate">{{ TvDisplayName::patient($call->patient) }}</p>
                                <p class="text-xs text-muted truncate">{{ TvDisplayName::professional($call->dentist) }}</p>
                            </div>
                            <span class="text-xs tabular-nums text-muted">{{ fmt_time($call->called_at) }}</span>
                        </div>
                    @endforeach
                </div>
            </section>
        </div>

        <div class="col-span-5 flex flex-col min-h-0" x-ref="mediaPanel" :class="{ 'opacity-40': dimMedia }">
            <div class="rounded-2xl bg-card border border-line/60 flex-1 overflow-hidden relative">
                @if ($media->isEmpty())
                    <div class="h-full flex items-center justify-center p-8">
                        <x-application-logo class="size-32 opacity-20" />
                    </div>
                @else
                    <div class="h-full" x-data="{ index: 0, items: @js($media->map(fn ($m) => ['kind' => $m->kind->value, 'url' => $m->playbackUrl()])->values()) }" x-init="if (items.length) setInterval(() => { index = (index + 1) % items.length }, 12000)">
                        <template x-for="(item, i) in items" :key="i">
                            <div x-show="index === i" class="absolute inset-0">
                                <template x-if="item.kind === 'youtube'">
                                    <iframe :src="item.url" class="w-full h-full" allow="autoplay; encrypted-media" title="Aviso"></iframe>
                                </template>
                                <template x-if="item.kind === 'video'">
                                    <video :src="item.url" class="w-full h-full object-cover" autoplay muted loop playsinline></video>
                                </template>
                                <template x-if="item.kind === 'image'">
                                    <img :src="item.url" alt="" class="w-full h-full object-cover">
                                </template>
                            </div>
                        </template>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <section class="shrink-0">
        <div class="flex items-center justify-between mb-2">
            <p class="text-xs font-bold uppercase tracking-widest text-accent">Consultorios y pacientes</p>
            <div class="flex items-center gap-4 text-[11px] font-semibold uppercase">
                <span class="flex items-center gap-1"><span class="size-2 rounded-full bg-ok"></span> En atención</span>
                <span class="flex items-center gap-1"><span class="size-2 rounded-full bg-warn"></span> En espera</span>
                <span class="flex items-center gap-1"><span class="size-2 rounded-full bg-accent"></span> Citado</span>
                <span class="text-muted">En espera: <strong class="text-ink">{{ $waitingCount }}</strong></span>
            </div>
        </div>
        <div class="grid grid-cols-3 gap-3 max-h-[280px] overflow-hidden">
            @foreach ($roomBlocks as $block)
                <div wire:key="room-{{ $block['room']->id }}" class="rounded-xl bg-card border border-line/60 overflow-hidden flex flex-col">
                    <div class="bg-surface px-3 py-2 border-b border-line/50">
                        <div class="flex items-center gap-2">
                            <span class="font-mono text-xs font-bold bg-accent text-white rounded px-1.5">{{ $block['room']->short_code }}</span>
                            <span class="text-[10px] font-bold uppercase text-muted truncate">{{ $block['specialty'] }}</span>
                        </div>
                        @if ($block['dentist'])
                            <p class="text-xs font-medium truncate mt-0.5">{{ TvDisplayName::professional($block['dentist']) }}</p>
                        @endif
                    </div>
                    <ul class="text-xs divide-y divide-line/40 overflow-y-auto flex-1">
                        @foreach ($block['appointments'] as $appointment)
                            @php $tone = WaitingRoomService::tvStatusColor($appointment->status); @endphp
                            <li wire:key="ra-{{ $appointment->id }}" class="flex items-center gap-2 px-2 py-1.5">
                                <span class="tabular-nums text-muted w-10">{{ fmt_time($appointment->starts_at) }}</span>
                                <span class="flex-1 truncate font-medium">{{ TvDisplayName::patient($appointment->patient) }}</span>
                                <span @class([
                                    'shrink-0 rounded-full px-1.5 py-0.5 text-[9px] font-bold uppercase',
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

    <footer class="shrink-0 rounded-xl bg-accent text-white text-center py-3 text-lg font-semibold tracking-wide">
        {{ $screen->footer_text ?? 'Agenda tu cita con nosotros' }}
    </footer>
</div>

@script
<script>
    Alpine.data('tvDisplay', (config) => ({
        latestCallId: config.latestCallId,
        voiceText: config.voiceText,
        voiceEnabled: config.voiceEnabled,
        dimMedia: false,
        clockTime: '',
        clockDate: '',
        init() {
            this.tickClock();
            setInterval(() => this.tickClock(), 1000);
            this.$watch('$wire.latestCallId', (id) => {
                if (id > this.latestCallId) {
                    this.onNewCall({ id, voiceText: this.$wire.voiceText });
                }
                this.latestCallId = id;
            });
        },
        tickClock() {
            const now = new Date();
            this.clockTime = now.toLocaleTimeString('es-PE', { hour: '2-digit', minute: '2-digit', hour12: false });
            this.clockDate = now.toLocaleDateString('es-PE', { weekday: 'long', day: 'numeric', month: 'long' });
        },
        onNewCall(detail) {
            this.dimMedia = true;
            setTimeout(() => { this.dimMedia = false; }, 10000);
            const bell = this.$refs.bell;
            if (bell) {
                bell.currentTime = 0;
                bell.play().catch(() => {});
            }
            if (this.voiceEnabled && detail.voiceText && window.speechSynthesis) {
                const utter = new SpeechSynthesisUtterance(detail.voiceText);
                utter.lang = 'es-PE';
                window.speechSynthesis.cancel();
                window.speechSynthesis.speak(utter);
            }
            this.$refs.callBanner?.classList.add('tv-call-pulse');
            setTimeout(() => this.$refs.callBanner?.classList.remove('tv-call-pulse'), 5000);
        },
    }));
</script>
@endscript

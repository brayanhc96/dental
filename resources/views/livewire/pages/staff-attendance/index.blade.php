<?php

use App\Enums\AttendanceKind;
use App\Services\Staff\StaffAttendanceService;
use App\Support\ClinicClock;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    #[Url(as: 'dia')]
    public string $day = '';

    public string $user_id = '';

    public string $note = '';

    public ?string $notice = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('staff_attendance.read'), 403);
        $this->normalizeDay();
    }

    public function updatedDay(): void
    {
        $this->resetErrorBag();
        $this->normalizeDay();
    }

    /** Un día mal escrito o imposible (31/02) en la URL vuelve a hoy en vez de romper la página. */
    private function normalizeDay(): void
    {
        $ok = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $this->day, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
        if (! $ok) {
            $this->day = ClinicClock::today()->format('Y-m-d');
        }
    }

    public function punch(string $kind, StaffAttendanceService $attendance): void
    {
        abort_unless(auth()->user()?->can('staff_attendance.write'), 403);
        $this->notice = null;
        $this->resetErrorBag();

        $this->validate(
            ['user_id' => ['required', 'integer'], 'note' => ['nullable', 'string', 'max:255']],
            ['user_id.required' => 'Elige un miembro del equipo.', 'note.max' => 'La nota no puede pasar de 255 caracteres.'],
        );

        $event = $attendance->clock((int) $this->user_id, AttendanceKind::from($kind), auth()->user(), null, $this->note ?: null);

        $this->note = '';
        $this->notice = $event->kind->label().' registrada: '.$event->user?->name.' a las '.fmt_time($event->at).'.';
        $this->day = ClinicClock::today()->format('Y-m-d');
    }

    public function with(StaffAttendanceService $attendance): array
    {
        $canWrite = (bool) auth()->user()?->can('staff_attendance.write');

        return [
            'canWrite' => $canWrite,
            'members' => $canWrite ? $attendance->members() : collect(),
            'events' => $attendance->events(null, $this->day),
            'report' => $attendance->dailyReport($this->day),
            'isToday' => $this->day === ClinicClock::today()->format('Y-m-d'),
        ];
    }

    public static function hours(int $seconds): string
    {
        return intdiv($seconds, 3600).' h '.intdiv($seconds % 3600, 60).' min';
    }
}; ?>

<div>
    <x-page-header title="Asistencia del personal" subtitle="Marcaciones de entrada y salida del equipo y horas del día." />

    @if ($notice)
        <p class="mb-4 rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink" role="status" data-testid="aviso-asistencia">{{ $notice }}</p>
    @endif

    @if ($canWrite)
        <form wire:submit.prevent class="card mb-4 p-4" aria-label="Marcar entrada o salida" novalidate>
            <p class="mb-3 text-sm font-semibold text-ink">Marcar entrada / salida</p>
            <x-form-error-summary />
            <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] sm:items-end">
                <x-select name="user_id" label="Miembro del equipo" wire:model="user_id" placeholder="Elige un miembro">
                    @foreach ($members as $member)
                        <option value="{{ $member->id }}">{{ $member->name }}</option>
                    @endforeach
                </x-select>
                <x-input name="note" label="Nota" wire:model="note" maxlength="255" placeholder="Opcional" />
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="btn-primary" wire:click="punch('in')" data-testid="marcar-entrada">
                        <i class="ph-duotone ph-sign-in" aria-hidden="true"></i> Marcar entrada
                    </button>
                    <button type="button" class="btn-outline" wire:click="punch('out')" data-testid="marcar-salida">
                        <i class="ph-duotone ph-sign-out" aria-hidden="true"></i> Marcar salida
                    </button>
                </div>
            </div>
        </form>
    @endif

    <div class="grid gap-4 md:grid-cols-2">
        <section class="card p-4" aria-labelledby="marcaciones-titulo">
            <div class="mb-3 flex flex-wrap items-end justify-between gap-2">
                <h2 id="marcaciones-titulo" class="text-sm font-semibold text-ink">{{ $isToday ? 'Marcaciones de hoy' : 'Marcaciones del día' }}</h2>
                <div class="w-44">
                    <x-input name="day" label="Día" type="date" wire:model.live="day" />
                </div>
            </div>
            @if ($events->isEmpty())
                <p class="text-sm text-mute" data-testid="sin-marcaciones">No hay marcaciones este día.</p>
            @else
                <ul class="divide-y divide-line text-sm" data-testid="marcaciones">
                    @foreach ($events as $event)
                        <li class="flex flex-wrap items-center gap-2 py-2" wire:key="evt-{{ $event->id }}">
                            <x-badge-status :status="$event->kind" />
                            <span class="font-medium text-ink">{{ $event->user?->name }}</span>
                            <span class="text-mute">{{ fmt_time($event->at) }}</span>
                            @if ($event->note)<span class="w-full text-xs text-mute">{{ $event->note }}</span>@endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="card p-4" aria-labelledby="reporte-titulo">
            <h2 id="reporte-titulo" class="mb-3 text-sm font-semibold text-ink">Horas del día</h2>
            @if ($report === [])
                <p class="text-sm text-mute">No hay marcaciones este día.</p>
            @else
                <ul class="divide-y divide-line text-sm" data-testid="reporte-asistencia">
                    @foreach ($report as $row)
                        <li class="flex items-center justify-between gap-2 py-2" wire:key="rep-{{ $row['user_id'] }}">
                            <span class="text-ink">{{ $row['full_name'] }}</span>
                            <span class="whitespace-nowrap tabular-nums text-ink-2">
                                {{ $this->hours($row['seconds']) }}
                                @if ($row['open'])<span class="ml-1 text-xs font-semibold text-ok">(sigue dentro)</span>@endif
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</div>

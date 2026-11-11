<?php

use App\Enums\AppointmentStatus;
use App\Enums\PatientStatus;
use App\Enums\ScheduleExceptionType;
use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\ClinicHour;
use App\Models\Patient;
use App\Models\ProfessionalSchedule;
use App\Models\Room;
use App\Models\ScheduleException;
use App\Models\Service;
use App\Models\User;
use App\Services\AppointmentBookingService;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    private const DEFAULT_COLOR = '#0E7490';

    private const DURATIONS = [15, 30, 45, 60, 90, 120];

    // Filtros de la barra; vacío = todos. Solo se aceptan profesionales visibles para el usuario.
    public string $filterDentist = '';

    public string $filterRoom = '';

    // Color de los eventos: 'professional' (color del odontólogo) o 'status' (por estado de la cita).
    public string $colorBy = 'professional';

    private const STATUS_COLORS = [
        'requested' => '#0369A1',
        'scheduled' => '#0E7490',
        'confirmed' => '#15803D',
        'waiting' => '#B45309',
        'in_chair' => '#6D28D9',
        'completed' => '#475569',
        'no_show' => '#B91C1C',
        'cancelled' => '#64748B',
    ];

    /** @return array<string, string> */
    public function statusColors(): array
    {
        return self::STATUS_COLORS;
    }

    public function updatedColorBy(): void
    {
        if (! in_array($this->colorBy, ['professional', 'status'], true)) {
            $this->colorBy = 'professional';
        }
        $this->dispatch('agenda-refresh');
    }

    // Diálogo. appointmentId null = cita nueva.
    public bool $dialogOpen = false;

    #[Locked]
    public ?int $appointmentId = null;

    #[Locked]
    public ?int $patientId = null;

    public string $patientLabel = '';

    public string $patientSearch = '';

    public string $dentistId = '';

    public string $roomId = '';

    public string $serviceId = '';

    public string $date = '';

    public string $startTime = '';

    public string $durationMin = '30';

    public string $reason = '';

    public string $notes = '';

    public string $cancelReason = '';

    public function mount(): void
    {
        $viewer = $this->viewer();

        abort_unless($viewer->can('appointments.view_own') || $viewer->can('appointments.view_all'), 403);

        if (! $viewer->can('appointments.view_all')) {
            $this->filterDentist = (string) $viewer->id;
        }
    }

    public function updatedFilterDentist(): void
    {
        $this->dispatch('agenda-refresh');
    }

    public function updatedFilterRoom(): void
    {
        $this->dispatch('agenda-refresh');
    }

    public function updatedServiceId(string $value): void
    {
        $minutes = Service::query()->whereKey((int) $value)->value('default_duration_min');

        if ($minutes !== null) {
            $this->durationMin = (string) $minutes;
        }
    }

    #[Computed]
    public function canManage(): bool
    {
        return $this->manages();
    }

    #[Computed]
    public function dentists(): Collection
    {
        return $this->visibleDentists();
    }

    #[Computed]
    public function rooms(): Collection
    {
        return Room::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();
    }

    #[Computed]
    public function services(): Collection
    {
        return Service::query()->where('is_active', true)->orderBy('name')->get();
    }

    #[Computed]
    public function patientResults(): Collection
    {
        $term = trim($this->patientSearch);

        if (mb_strlen($term) < 2) {
            return collect();
        }

        return Patient::query()
            ->whereIn('status', [PatientStatus::Active->value, PatientStatus::Prospect->value])
            ->search($term)
            ->orderBy('paternal_surname')
            ->orderBy('first_names')
            ->limit(8)
            ->get();
    }

    /** @return list<int> */
    #[Computed]
    public function durationOptions(): array
    {
        $options = self::DURATIONS;
        $current = (int) $this->durationMin;

        if ($current > 0 && ! in_array($current, $options, true)) {
            $options[] = $current;
            sort($options);
        }

        return $options;
    }

    #[Computed]
    public function appointment(): ?Appointment
    {
        return $this->appointmentId === null ? null : $this->visibleAppointment($this->appointmentId);
    }

    /** Cita nueva: se puede si gestiona la agenda. Existente: solo en estados que aún no cerraron. */
    #[Computed]
    public function editable(): bool
    {
        if (! $this->manages()) {
            return false;
        }

        return $this->appointmentId === null
            || $this->statusEditable($this->visibleAppointment($this->appointmentId)->status);
    }

    #[Computed]
    public function cancellable(): bool
    {
        return $this->manages()
            && $this->appointmentId !== null
            && $this->visibleAppointment($this->appointmentId)->status->canTransitionTo(AppointmentStatus::Cancelled);
    }

    /** @return list<array{value: string, label: string}> */
    #[Computed]
    public function transitions(): array
    {
        if (! $this->manages() || $this->appointmentId === null) {
            return [];
        }

        $current = $this->visibleAppointment($this->appointmentId)->status;

        return collect(AppointmentStatus::cases())
            ->reject(fn (AppointmentStatus $to) => in_array($to, [AppointmentStatus::Requested, AppointmentStatus::Cancelled], true))
            ->filter(fn (AppointmentStatus $to) => $current->canTransitionTo($to))
            ->map(fn (AppointmentStatus $to) => ['value' => $to->value, 'label' => self::transitionLabel($to)])
            ->values()
            ->all();
    }

    /** @return array<string, mixed> */
    #[Computed]
    public function calendarOptions(): array
    {
        return [
            'timeZone' => ClinicClock::timezone(),
            'canManage' => $this->manages(),
            // shortcut: rango fijo 07–21 h; subir si la clínica abre o cierra fuera de ese rango.
            'slotMinTime' => '07:00:00',
            'slotMaxTime' => '21:00:00',
        ];
    }

    /**
     * Eventos y horarios para FullCalendar (lo pide el navegador con el rango visible).
     *
     * @return array{events: list<array<string, mixed>>, businessHours: list<array<string, mixed>>}
     */
    public function agendaFeed(string $start, string $end): array
    {
        $viewer = $this->viewer();
        $from = CarbonImmutable::parse($start)->utc();
        $to = CarbonImmutable::parse($end)->utc();
        $dentistId = $this->dentistFilterId();
        $roomId = $this->filterRoom !== '' ? (int) $this->filterRoom : null;
        $canSeeAlerts = $viewer->can('clinical.alerts.view') || $viewer->can('clinical.view');

        $appointments = Appointment::query()
            ->visibleTo($viewer)
            ->with(['patient.medicalHistory', 'dentist', 'room'])
            ->where('starts_at', '<', $to)
            ->where('ends_at', '>', $from)
            ->when($dentistId !== null, fn ($query) => $query->where('dentist_id', $dentistId))
            ->when($roomId !== null, fn ($query) => $query->where('room_id', $roomId))
            ->get();

        $events = $appointments
            ->map(fn (Appointment $appointment) => $this->appointmentEvent($appointment, $canSeeAlerts))
            ->concat($this->closureEvents($from, $to, $dentistId))
            ->values()
            ->all();

        return ['events' => $events, 'businessHours' => $this->businessHours($dentistId)];
    }

    public function openNew(string $date = '', string $time = ''): void
    {
        $this->authorize('create', Appointment::class);
        $this->resetForm();

        $now = ClinicClock::now();
        $dentists = $this->visibleDentists();
        $filtered = $this->dentistFilterId();

        $this->date = $date !== '' ? $date : $now->toDateString();
        $this->startTime = $time !== '' ? $time : $now->addMinutes(15 - $now->minute % 15)->format('H:i');
        $this->dentistId = match (true) {
            $filtered !== null => (string) $filtered,
            $dentists->count() === 1 => (string) $dentists->first()->id,
            default => '',
        };
        $this->roomId = $this->filterRoom;
        $this->dialogOpen = true;
    }

    public function openAppointment(int $id): void
    {
        $appointment = $this->visibleAppointment($id);
        $this->authorize('view', $appointment);
        $this->resetForm();

        $start = ClinicClock::toLocal($appointment->starts_at);

        $this->appointmentId = $appointment->id;
        $this->patientId = (int) $appointment->patient_id;
        $this->patientLabel = $appointment->patient?->full_name ?? 'Paciente no disponible';
        $this->dentistId = (string) $appointment->dentist_id;
        $this->roomId = (string) $appointment->room_id;
        $this->serviceId = (string) $appointment->service_id;
        $this->date = $start->toDateString();
        $this->startTime = $start->format('H:i');
        $this->durationMin = (string) abs($appointment->starts_at->diffInMinutes($appointment->ends_at));
        $this->reason = (string) $appointment->reason;
        $this->notes = (string) $appointment->notes;
        $this->dialogOpen = true;
    }

    public function closeDialog(): void
    {
        $this->dialogOpen = false;
        $this->resetForm();
    }

    public function pickPatient(int $id): void
    {
        $patient = Patient::query()
            ->whereIn('status', [PatientStatus::Active->value, PatientStatus::Prospect->value])
            ->findOrFail($id);

        $this->authorize('view', $patient);

        $this->patientId = $patient->id;
        $this->patientLabel = $patient->full_name;
        $this->patientSearch = '';
        $this->resetErrorBag('patient_id');
    }

    public function clearPatient(): void
    {
        $this->patientId = null;
        $this->patientLabel = '';
    }

    public function save(AppointmentBookingService $bookings): void
    {
        $isNew = $this->appointmentId === null;

        $data = Validator::make([
            'patient_id' => $this->patientId,
            'dentist_id' => $this->dentistId,
            'room_id' => $this->nullable($this->roomId),
            'service_id' => $this->nullable($this->serviceId),
            'date' => $this->date,
            'start_time' => $this->startTime,
            'duration_min' => $this->durationMin,
            'reason' => $this->nullable($this->reason),
            'notes' => $this->nullable($this->notes),
        ], [
            'patient_id' => [$isNew ? 'required' : 'nullable', 'integer'],
            'dentist_id' => ['required', 'integer'],
            'room_id' => ['nullable', 'integer'],
            'service_id' => ['nullable', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'duration_min' => ['required', Rule::in(self::DURATIONS)],
            'reason' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [], [
            'patient_id' => 'paciente',
            'dentist_id' => 'profesional',
            'room_id' => 'sillón',
            'service_id' => 'servicio',
            'date' => 'fecha',
            'start_time' => 'hora de inicio',
            'duration_min' => 'duración',
            'reason' => 'motivo',
            'notes' => 'notas',
        ])->validate();

        $start = ClinicClock::fromLocal($data['date'], $data['start_time']);
        $end = $start->addMinutes((int) $data['duration_min']);
        $dentistId = (int) $data['dentist_id'];
        $roomId = $data['room_id'] === null ? null : (int) $data['room_id'];

        if ($isNew) {
            $this->authorize('create', Appointment::class);

            $bookings->create([
                'patient_id' => (int) $data['patient_id'],
                'dentist_id' => $dentistId,
                'room_id' => $roomId,
                'service_id' => $data['service_id'] === null ? null : (int) $data['service_id'],
                'starts_at' => $start,
                'ends_at' => $end,
                'reason' => $data['reason'],
                'notes' => $data['notes'],
            ]);

            $message = 'Cita agendada.';
        } else {
            $appointment = $this->editableAppointment();
            $timeChanged = ! $appointment->starts_at->equalTo($start) || ! $appointment->ends_at->equalTo($end);
            $resourcesChanged = $dentistId !== (int) $appointment->dentist_id
                || $roomId !== ($appointment->room_id === null ? null : (int) $appointment->room_id);

            // Dos pasos del servicio (horario y recursos): en una transacción para no dejar la cita a medias.
            DB::transaction(function () use ($bookings, $appointment, $start, $end, $dentistId, $roomId, $timeChanged, $resourcesChanged): void {
                $current = $timeChanged ? $bookings->reschedule($appointment, $start, $end, $roomId) : $appointment;

                if ($resourcesChanged) {
                    $bookings->changeResources($current, $dentistId, $roomId);
                }
            });

            $message = 'Cita actualizada.';
        }

        $this->closeDialog();
        $this->dispatch('agenda-refresh');
        $this->dispatch('toast', message: $message, type: 'ok');
    }

    public function transition(string $to, AppointmentBookingService $bookings): void
    {
        $target = AppointmentStatus::tryFrom($to);
        abort_if($target === null || $target === AppointmentStatus::Cancelled, 422);

        $appointment = $this->visibleAppointment((int) $this->appointmentId);
        $this->authorize('transition', $appointment);

        $bookings->transition($appointment, $target);
        unset($this->appointment, $this->transitions, $this->editable, $this->cancellable);

        $this->dispatch('agenda-refresh');
        $this->dispatch('toast', message: 'Estado actualizado: '.$target->label().'.', type: 'ok');
    }

    public function cancelAppointment(AppointmentBookingService $bookings): void
    {
        $appointment = $this->editableAppointment();
        $bookings->transition($appointment, AppointmentStatus::Cancelled, $this->cancelReason);

        $this->closeDialog();
        $this->dispatch('agenda-refresh');
        $this->dispatch('toast', message: 'Cita cancelada.', type: 'ok');
    }

    /**
     * Arrastrar o estirar en el calendario. Devuelve el aviso de error (null si se movió) para que FullCalendar revierta.
     */
    public function moveAppointment(int $id, string $startIso, string $endIso, AppointmentBookingService $bookings): ?string
    {
        $appointment = $this->visibleAppointment($id);

        if ($this->viewer()->cannot('update', $appointment)) {
            return 'No tienes permiso para mover esta cita.';
        }

        if (! $this->statusEditable($appointment->status)) {
            return 'Esta cita ya no se puede mover.';
        }

        try {
            $bookings->reschedule(
                $appointment,
                CarbonImmutable::parse($startIso)->utc(),
                CarbonImmutable::parse($endIso)->utc(),
            );
        } catch (ValidationException $exception) {
            return (string) (collect($exception->errors())->flatten()->first() ?? 'No se pudo mover la cita.');
        }

        return null;
    }

    private function viewer(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    private function manages(): bool
    {
        return $this->viewer()->can('appointments.manage');
    }

    /** @return Collection<int, User> */
    private function visibleDentists(): Collection
    {
        $viewer = $this->viewer();

        if ($viewer->can('appointments.view_all')) {
            return User::query()->role(UserRole::Dentist->value)->where('is_active', true)->orderBy('name')->get();
        }

        return collect([$viewer]);
    }

    private function dentistFilterId(): ?int
    {
        if ($this->filterDentist === '') {
            return null;
        }

        $id = (int) $this->filterDentist;

        return $this->visibleDentists()->contains('id', $id) ? $id : null;
    }

    private function visibleAppointment(int $id): Appointment
    {
        return Appointment::query()
            ->visibleTo($this->viewer())
            ->with(['patient', 'dentist', 'room'])
            ->findOrFail($id);
    }

    /** Cita que el usuario puede cambiar; si el estado ya cerró, avisa bajo el estado. */
    private function editableAppointment(): Appointment
    {
        $appointment = $this->visibleAppointment((int) $this->appointmentId);
        $this->authorize('update', $appointment);

        if (! $this->statusEditable($appointment->status)) {
            throw ValidationException::withMessages(['status' => 'Esta cita ya no se puede editar.']);
        }

        return $appointment;
    }

    private function statusEditable(AppointmentStatus $status): bool
    {
        return in_array($status, [
            AppointmentStatus::Requested,
            AppointmentStatus::Scheduled,
            AppointmentStatus::Confirmed,
            AppointmentStatus::Waiting,
        ], true);
    }

    private function nullable(string $value): ?string
    {
        return $value === '' ? null : $value;
    }

    private function resetForm(): void
    {
        $this->reset([
            'appointmentId', 'patientId', 'patientLabel', 'patientSearch', 'dentistId', 'roomId', 'serviceId',
            'date', 'startTime', 'reason', 'notes', 'cancelReason',
        ]);
        $this->durationMin = '30';
        $this->resetErrorBag();
        unset($this->appointment, $this->transitions, $this->editable, $this->cancellable);
    }

    /** @return array<string, mixed> */
    private function appointmentEvent(Appointment $appointment, bool $canSeeAlerts): array
    {
        $color = $this->colorBy === 'status'
            ? self::STATUS_COLORS[$appointment->status->value]
            : ($appointment->dentist?->agenda_color ?: self::DEFAULT_COLOR);

        return [
            'id' => $appointment->id,
            'title' => $appointment->patient?->full_name ?? 'Paciente no disponible',
            'start' => $appointment->starts_at->toIso8601String(),
            'end' => $appointment->ends_at->toIso8601String(),
            'backgroundColor' => $color,
            'borderColor' => $color,
            'classNames' => ['fc-appt', 'fc-appt--'.$appointment->status->value],
            'editable' => $this->statusEditable($appointment->status),
            'extendedProps' => [
                'status' => $appointment->status->label(),
                'professional' => $appointment->dentist?->name,
                'room' => $appointment->room?->name,
                // Banner de riesgo: con clinical.view el detalle completo; con clinical.alerts.view solo el banner.
                'alert' => $canSeeAlerts && ($appointment->patient?->alertBanner() ?? []) !== [],
            ],
        ];
    }

    /** @return Collection<int, array<string, mixed>> */
    private function closureEvents(CarbonImmutable $from, CarbonImmutable $to, ?int $dentistId): Collection
    {
        $scope = $dentistId !== null ? [$dentistId] : $this->visibleDentists()->pluck('id')->all();

        return ScheduleException::query()
            ->whereIn('type', [
                ScheduleExceptionType::Holiday->value,
                ScheduleExceptionType::Vacation->value,
                ScheduleExceptionType::Block->value,
            ])
            ->where('starts_at', '<', $to)
            ->where('ends_at', '>', $from)
            ->where(fn ($query) => $query->whereNull('user_id')->orWhereIn('user_id', $scope))
            ->get()
            ->map(fn (ScheduleException $closure) => [
                'id' => 'closure-'.$closure->id,
                'title' => $closure->reason,
                'start' => $closure->starts_at->toIso8601String(),
                'end' => $closure->ends_at->toIso8601String(),
                'display' => 'background',
                'editable' => false,
                'classNames' => ['fc-closed', 'fc-closed--'.$closure->type->value],
            ]);
    }

    /** @return list<array{daysOfWeek: list<int>, startTime: string, endTime: string}> */
    private function businessHours(?int $dentistId): array
    {
        $turns = $dentistId !== null
            ? ProfessionalSchedule::query()->where('user_id', $dentistId)->get()
            : ClinicHour::query()->get();

        return $turns->map(fn ($turn) => [
            // FullCalendar: 0 = domingo. Nuestro weekday es ISO (7 = domingo).
            'daysOfWeek' => [$turn->weekday % 7],
            'startTime' => substr((string) $turn->start_time, 0, 5),
            'endTime' => substr((string) $turn->end_time, 0, 5),
        ])->values()->all();
    }

    private static function transitionLabel(AppointmentStatus $to): string
    {
        return match ($to) {
            AppointmentStatus::Requested => 'Solicitud',
            AppointmentStatus::Scheduled => 'Programar',
            AppointmentStatus::Confirmed => 'Confirmar',
            AppointmentStatus::Waiting => 'Marcar llegada',
            AppointmentStatus::InChair => 'Atender',
            AppointmentStatus::Completed => 'Marcar atendida',
            AppointmentStatus::NoShow => 'No asistió',
            AppointmentStatus::Cancelled => 'Cancelar',
        };
    }
}; ?>

<div>
    <x-page-header title="Agenda" subtitle="Citas por profesional y sillón. Horas en hora de Lima.">
        <x-slot:actions>
            @if ($this->canManage)
                <button type="button" class="btn-primary" wire:click="openNew">Nueva cita</button>
            @endif
        </x-slot:actions>
    </x-page-header>

    <div class="mb-4 flex flex-wrap items-end gap-3">
        <x-select name="filter_dentist" label="Profesional" wire:model.live="filterDentist" placeholder="Todos" class="min-w-[14rem]">
            @foreach ($this->dentists as $dentist)
                <option value="{{ $dentist->id }}">{{ trim(($dentist->title_prefix ?? '').' '.$dentist->name) }}</option>
            @endforeach
        </x-select>
        <x-select name="filter_room" label="Sillón" wire:model.live="filterRoom" placeholder="Todos" class="min-w-[12rem]">
            @foreach ($this->rooms as $room)
                <option value="{{ $room->id }}">{{ $room->name }}</option>
            @endforeach
        </x-select>
        <x-select name="color_by" label="Colorear por" wire:model.live="colorBy" class="min-w-[12rem]">
            <option value="professional">Profesional</option>
            <option value="status">Estado de la cita</option>
        </x-select>
        @can('agenda.feeds.manage')
            <a href="{{ route('appointments.feeds') }}" class="btn-secondary">Calendarios externos (ICS)</a>
        @endcan
    </div>

    @if ($colorBy === 'status')
        <ul class="mb-3 flex flex-wrap gap-3 text-xs" aria-label="Leyenda de estados">
            @foreach (\App\Enums\AppointmentStatus::cases() as $status)
                <li class="flex items-center gap-1">
                    <span class="inline-block h-3 w-3 rounded-sm" style="background: {{ $this->statusColors()[$status->value] ?? '#64748B' }}"></span>{{ $status->label() }}
                </li>
            @endforeach
        </ul>
    @endif

    <section class="card p-3 nav:p-5" aria-label="Calendario de citas">
        {{-- wire:ignore: FullCalendar mantiene su DOM; los datos llegan por agendaFeed(). --}}
        <div wire:ignore
             x-data="{ calendar: null }"
             x-init="window.agendaCalendar($el, $wire, @js($this->calendarOptions)).then((c) => calendar = c)"
             x-on:agenda-refresh.window="calendar?.refetchEvents()"
             class="agenda-calendar"></div>
    </section>

    @if ($dialogOpen)
        <div class="fixed inset-0 z-40 flex items-end justify-center nav:items-center nav:p-6"
             wire:keydown.escape.window="closeDialog">
            <div class="absolute inset-0 bg-black/50" wire:click="closeDialog" aria-hidden="true"></div>

            <div role="dialog" aria-modal="true" aria-labelledby="appointment-dialog-title"
                 x-data="{}" x-init="$nextTick(() => $el.querySelector('[data-autofocus]')?.focus())"
                 class="relative max-h-[92vh] w-full overflow-y-auto rounded-t-2xl border border-line bg-card p-5 shadow-card nav:max-w-xl nav:rounded-xl nav:p-6">
                <header class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 id="appointment-dialog-title" class="truncate text-lg font-bold text-ink">
                            {{ $appointmentId === null ? 'Nueva cita' : $patientLabel }}
                        </h2>
                        @if ($this->appointment)
                            <p class="mt-1 flex flex-wrap items-center gap-2 text-xs text-mute">
                                <span class="num">{{ $this->appointment->public_code }}</span>
                                <x-badge-status :status="$this->appointment->status" />
                            </p>
                        @endif
                    </div>
                    <button type="button" class="btn-ghost h-9 px-2" wire:click="closeDialog" aria-label="Cerrar">
                        <i class="ph-duotone ph-x text-lg" aria-hidden="true"></i>
                    </button>
                </header>

                @if ($appointmentId !== null)
                    <div class="mt-3 flex flex-wrap gap-2">
                        <a href="{{ route('appointments.ics', $appointmentId) }}" class="btn-outline h-9 px-3 text-xs">Descargar .ics</a>
                        <a href="{{ route('appointments.qr', $appointmentId) }}" class="btn-outline h-9 px-3 text-xs" target="_blank" rel="noopener">QR de check-in</a>
                    </div>
                @endif

                @if ($this->transitions !== [])
                    <div class="mt-4">
                        <p class="field-label">Cambiar estado</p>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($this->transitions as $option)
                                <button type="button" class="btn-outline h-9 px-3 text-xs" wire:click="transition('{{ $option['value'] }}')">{{ $option['label'] }}</button>
                            @endforeach
                        </div>
                        <x-field-error name="status" />
                    </div>
                @endif

                {{-- PASO C: registrar atención solo con cita en atención y permiso clínico (odontólogo/admin). --}}
                @if ($this->appointment && $this->appointment->status === \App\Enums\AppointmentStatus::InChair && auth()->user()?->can('clinical.view'))
                    <div class="mt-4">
                        <a href="{{ route('appointments.attend', $this->appointment) }}" wire:navigate class="btn-primary w-full justify-center">Registrar atención</a>
                    </div>
                @endif

                @unless ($this->editable)
                    <p class="mt-4 text-sm text-mute">Solo lectura.</p>
                @endunless

                <form wire:submit="save" class="mt-5 space-y-4" novalidate>
                    <div>
                        <span class="field-label">Paciente</span>
                        @if ($appointmentId !== null)
                            <p class="flex h-11 items-center rounded-md border border-line-field bg-card px-3 text-[15px] font-medium text-ink">{{ $patientLabel }}</p>
                        @elseif ($patientId !== null)
                            <div class="flex h-11 items-center justify-between gap-2 rounded-md border border-line-field bg-accent-50 px-3">
                                <span class="truncate text-[15px] font-medium text-ink">{{ $patientLabel }}</span>
                                <button type="button" class="text-sm font-medium text-accent hover:underline" wire:click="clearPatient">Cambiar</button>
                            </div>
                        @else
                            <input id="patient-search" type="search" name="patient_search" autocomplete="off" data-autofocus
                                   placeholder="Nombre, DNI, HC o celular" wire:model.live.debounce.300ms="patientSearch"
                                   class="field" @error('patient_id') aria-invalid="true" aria-describedby="patient_id-error" @enderror>
                            @if (mb_strlen(trim($patientSearch)) >= 2)
                                <ul class="mt-2 divide-y divide-line overflow-hidden rounded-md border border-line bg-card" aria-label="Resultados de pacientes">
                                    @forelse ($this->patientResults as $result)
                                        <li>
                                            <button type="button" wire:click="pickPatient({{ $result->id }})"
                                                    class="flex w-full items-center justify-between gap-3 px-3 py-2.5 text-left text-sm hover:bg-accent-50">
                                                <span class="font-medium text-ink">{{ $result->full_name }}</span>
                                                <span class="shrink-0 text-xs text-mute">{{ $result->document_number ?: $result->clinical_record_number }}</span>
                                            </button>
                                        </li>
                                    @empty
                                        <li class="px-3 py-2.5 text-sm text-mute">Sin coincidencias.</li>
                                    @endforelse
                                </ul>
                            @endif
                        @endif
                        <x-field-error name="patient_id" />
                    </div>

                    <div class="grid gap-4 xs:grid-cols-2">
                        <x-select name="dentist_id" label="Profesional" wire:model="dentistId" placeholder="Elige un profesional" :disabled="! $this->editable">
                            @foreach ($this->dentists as $dentist)
                                <option value="{{ $dentist->id }}">{{ trim(($dentist->title_prefix ?? '').' '.$dentist->name) }}</option>
                            @endforeach
                        </x-select>
                        <x-select name="room_id" label="Sillón" wire:model="roomId" placeholder="Sin sillón" :disabled="! $this->editable">
                            @foreach ($this->rooms as $room)
                                <option value="{{ $room->id }}">{{ $room->name }}</option>
                            @endforeach
                        </x-select>
                    </div>

                    <div class="grid gap-4 xs:grid-cols-2">
                        <x-input name="date" type="date" label="Fecha" wire:model="date" :disabled="! $this->editable" />
                        <x-input name="start_time" type="time" step="900" label="Hora de inicio" wire:model="startTime" :disabled="! $this->editable" />
                    </div>

                    <div class="grid gap-4 xs:grid-cols-2">
                        <x-select name="duration_min" label="Duración" wire:model="durationMin" placeholder="" :disabled="! $this->editable">
                            @foreach ($this->durationOptions as $minutes)
                                <option value="{{ $minutes }}">{{ $minutes }} min</option>
                            @endforeach
                        </x-select>
                        <x-select name="service_id" label="Servicio" wire:model.live="serviceId" placeholder="Sin servicio" :disabled="$appointmentId !== null || ! $this->editable">
                            @foreach ($this->services as $service)
                                <option value="{{ $service->id }}">{{ $service->name }}</option>
                            @endforeach
                        </x-select>
                    </div>

                    <x-input name="reason" label="Motivo" placeholder="Ej.: control, limpieza, dolor" wire:model="reason" :disabled="$appointmentId !== null || ! $this->editable" />
                    <x-textarea name="notes" label="Notas" rows="2" wire:model="notes" :disabled="$appointmentId !== null || ! $this->editable" />

                    <div class="flex flex-col-reverse gap-2 pt-2 xs:flex-row xs:justify-end">
                        <button type="button" class="btn-outline" wire:click="closeDialog">Cerrar</button>
                        @if ($this->editable)
                            <button type="submit" class="btn-primary" wire:loading.attr="disabled">{{ $appointmentId === null ? 'Agendar cita' : 'Guardar cambios' }}</button>
                        @endif
                    </div>
                </form>

                @if ($this->cancellable)
                    <div class="mt-6 border-t border-line pt-4">
                        <x-textarea name="cancel_reason" label="Motivo de la cancelación" rows="2" wire:model="cancelReason" />
                        <div class="mt-3 flex justify-end">
                            <button type="button" class="btn-danger" wire:click="cancelAppointment">Cancelar cita</button>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    @endif
</div>

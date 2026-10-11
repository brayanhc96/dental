<?php

use App\Enums\ScheduleExceptionType;
use App\Enums\UserRole;
use App\Models\ClinicHour;
use App\Models\ProfessionalSchedule;
use App\Models\Room;
use App\Models\ScheduleException;
use App\Models\User;
use App\Services\ClinicHoursGuard;
use App\Support\ClinicClock;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    /** @var array<int, string> */
    public const WEEKDAYS = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];

    // Turno de la clínica
    public int $turn_weekday = 1;

    public string $turn_start = '09:00';

    public string $turn_end = '13:00';

    // Sillón / consultorio
    public string $room_name = '';

    public string $room_color = '#0F766E';

    // Excepción: feriado, vacaciones, bloqueo u horario reducido
    public string $exc_type = 'holiday';

    public string $exc_date = '';

    public string $exc_date_end = '';

    public bool $exc_all_day = true;

    public string $exc_start = '09:00';

    public string $exc_end = '13:00';

    public string $exc_reason = '';

    public ?int $exc_user_id = null;

    public ?int $exc_room_id = null;

    // Horario por profesional
    public ?int $pro_user_id = null;

    public int $pro_weekday = 1;

    public string $pro_start = '09:00';

    public string $pro_end = '13:00';

    public ?int $pro_room_id = null;

    public function mount(): void
    {
        $this->authorizeManage();
        $this->exc_date = ClinicClock::today()->format('Y-m-d');
    }

    public function addTurn(ClinicHoursGuard $guard): void
    {
        $this->authorizeManage();
        $clinicId = (int) auth()->user()->clinic_id;

        $this->validate([
            'turn_weekday' => ['required', 'integer', 'between:1,7'],
            'turn_start' => ['required', 'date_format:H:i'],
            'turn_end' => ['required', 'date_format:H:i'],
        ]);

        $start = $this->turn_start.':00';
        $end = $this->turn_end.':00';

        if ($end <= $start) {
            $this->addError('turn_end', 'La hora de fin debe ser posterior a la de inicio.');

            return;
        }

        if ($guard->overlaps($clinicId, $this->turn_weekday, $start, $end)) {
            $this->addError('turn_start', 'El turno se cruza con otro turno del mismo día.');

            return;
        }

        $turn = ClinicHour::query()->create([
            'clinic_id' => $clinicId,
            'weekday' => $this->turn_weekday,
            'start_time' => $start,
            'end_time' => $end,
        ]);

        $this->audit('settings.schedule.updated', $turn, [], ['change' => 'turn_added', 'weekday' => $turn->weekday, 'start' => $start, 'end' => $end]);
        session()->flash('status', 'Turno agregado.');
    }

    public function deleteTurn(int $id): void
    {
        $this->authorizeManage();

        $turn = ClinicHour::query()->findOrFail($id);
        $turn->delete();
        $this->audit('settings.schedule.updated', $turn, ['weekday' => $turn->weekday], ['change' => 'turn_removed']);
        session()->flash('status', 'Turno eliminado.');
    }

    public function addRoom(): void
    {
        $this->authorizeManage();
        $clinicId = (int) auth()->user()->clinic_id;

        $validated = $this->validate([
            'room_name' => ['required', 'string', 'min:2', 'max:60', Rule::unique('rooms', 'name')->where('clinic_id', $clinicId)],
            'room_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ], [
            'room_name.unique' => 'Ya existe un sillón con ese nombre.',
        ]);

        $shortCode = $this->nextRoomShortCode($clinicId);

        $room = Room::query()->create([
            'clinic_id' => $clinicId,
            'name' => $validated['room_name'],
            'short_code' => $shortCode,
            'color' => $validated['room_color'],
            'is_active' => true,
            'sort_order' => (int) Room::query()->max('sort_order') + 1,
        ]);

        $this->room_name = '';
        $this->audit('settings.schedule.updated', $room, [], ['change' => 'room_added', 'name' => $room->name]);
        session()->flash('status', 'Sillón agregado.');
    }

    public function toggleRoom(int $id): void
    {
        $this->authorizeManage();

        $room = Room::query()->findOrFail($id);
        $old = ['is_active' => $room->is_active];
        $room->update(['is_active' => ! $room->is_active]);
        $this->audit('settings.schedule.updated', $room, $old, ['is_active' => $room->is_active]);
    }

    public function addException(): void
    {
        $this->authorizeManage();
        $clinicId = (int) auth()->user()->clinic_id;

        $validated = $this->validate([
            'exc_type' => ['required', Rule::enum(ScheduleExceptionType::class)],
            'exc_date' => ['required', 'date'],
            'exc_date_end' => ['nullable', 'date', 'after_or_equal:exc_date'],
            'exc_start' => ['required_unless:exc_all_day,true', 'nullable', 'date_format:H:i'],
            'exc_end' => ['required_unless:exc_all_day,true', 'nullable', 'date_format:H:i'],
            'exc_reason' => ['required', 'string', 'min:3', 'max:150'],
            'exc_user_id' => ['nullable', Rule::exists('users', 'id')->where('clinic_id', $clinicId)],
            'exc_room_id' => ['nullable', Rule::exists('rooms', 'id')->where('clinic_id', $clinicId)],
        ], [], [
            'exc_type' => 'tipo', 'exc_date' => 'fecha', 'exc_date_end' => 'fecha de fin',
            'exc_start' => 'hora de inicio', 'exc_end' => 'hora de fin', 'exc_reason' => 'motivo',
        ]);

        $from = $this->exc_all_day ? '00:00' : $this->exc_start;
        // El campo «Hasta» llega como '' cuando está vacío: ?: y no ?? (si no, la fecha queda vacía).
        $untilDate = $validated['exc_date_end'] ?: $validated['exc_date'];
        $until = $this->exc_all_day
            ? ClinicClock::fromLocal($untilDate, '00:00')->addDay()
            : ClinicClock::fromLocal($untilDate, $this->exc_end);
        $startsAt = ClinicClock::fromLocal($validated['exc_date'], $from);

        if ($until <= $startsAt) {
            $this->addError('exc_end', 'El fin debe ser posterior al inicio.');

            return;
        }

        $exception = ScheduleException::query()->create([
            'clinic_id' => $clinicId,
            'user_id' => $validated['exc_user_id'] ?: null,
            'room_id' => $validated['exc_room_id'] ?: null,
            'type' => $validated['exc_type'],
            'starts_at' => $startsAt,
            'ends_at' => $until,
            'reason' => $validated['exc_reason'],
            'created_by' => auth()->id(),
        ]);

        $this->exc_reason = '';
        $this->audit('settings.schedule.updated', $exception, [], ['change' => 'exception_added', 'type' => $exception->type->value, 'starts_at' => $exception->starts_at->toIso8601String()]);
        session()->flash('status', 'Excepción registrada.');
    }

    public function deleteException(int $id): void
    {
        $this->authorizeManage();

        $exception = ScheduleException::query()->findOrFail($id);
        $exception->delete();
        $this->audit('settings.schedule.updated', $exception, ['type' => $exception->type->value], ['change' => 'exception_removed']);
        session()->flash('status', 'Excepción eliminada.');
    }

    public function addProfessionalTurn(): void
    {
        $this->authorizeManage();
        $clinicId = (int) auth()->user()->clinic_id;

        $validated = $this->validate([
            'pro_user_id' => ['required', Rule::exists('users', 'id')->where('clinic_id', $clinicId)],
            'pro_weekday' => ['required', 'integer', 'between:1,7'],
            'pro_start' => ['required', 'date_format:H:i'],
            'pro_end' => ['required', 'date_format:H:i'],
            'pro_room_id' => ['nullable', Rule::exists('rooms', 'id')->where('clinic_id', $clinicId)],
        ]);

        $professional = User::query()->role(UserRole::Dentist->value)->whereKey($validated['pro_user_id'])->first();

        if ($professional === null) {
            $this->addError('pro_user_id', 'Solo se puede asignar horario a un odontólogo.');

            return;
        }

        $start = $validated['pro_start'].':00';
        $end = $validated['pro_end'].':00';

        if ($end <= $start) {
            $this->addError('pro_end', 'La hora de fin debe ser posterior a la de inicio.');

            return;
        }

        $overlaps = ProfessionalSchedule::query()
            ->where('user_id', $professional->id)
            ->where('weekday', $validated['pro_weekday'])
            ->get()
            ->contains(fn (ProfessionalSchedule $turn) => $start < $turn->end_time && $end > $turn->start_time);

        if ($overlaps) {
            $this->addError('pro_start', 'Se cruza con otro horario de esa persona el mismo día.');

            return;
        }

        $proTurn = ProfessionalSchedule::query()->create([
            'clinic_id' => $clinicId,
            'user_id' => $professional->id,
            'weekday' => $validated['pro_weekday'],
            'start_time' => $start,
            'end_time' => $end,
            'room_id' => $validated['pro_room_id'] ?: null,
        ]);

        $this->audit('settings.schedule.updated', $proTurn, [], ['change' => 'professional_added', 'user_id' => $proTurn->user_id, 'weekday' => $proTurn->weekday]);
        session()->flash('status', 'Horario del profesional agregado.');
    }

    public function deleteProfessionalTurn(int $id): void
    {
        $this->authorizeManage();

        $proTurn = ProfessionalSchedule::query()->findOrFail($id);
        $proTurn->delete();
        $this->audit('settings.schedule.updated', $proTurn, ['user_id' => $proTurn->user_id], ['change' => 'professional_removed']);
        session()->flash('status', 'Horario eliminado.');
    }

    /** @param array<string, mixed> $old @param array<string, mixed> $new */
    private function audit(string $action, \Illuminate\Database\Eloquent\Model $model, array $old, array $new): void
    {
        app(\App\Services\AuditLogger::class)->log($action, $model, $old, $new);
    }

    private function nextRoomShortCode(int $clinicId): string
    {
        $n = (int) Room::query()->where('clinic_id', $clinicId)->count() + 1;
        do {
            $code = 'C-'.$n;
            $n++;
        } while (Room::query()->where('clinic_id', $clinicId)->where('short_code', $code)->exists());

        return $code;
    }

    private function authorizeManage(): void
    {
        abort_unless(auth()->user()?->can('settings.manage'), 403);
    }

    public function with(): array
    {
        return [
            'weekdays' => self::WEEKDAYS,
            'turnsByDay' => ClinicHour::query()->orderBy('weekday')->orderBy('start_time')->get()->groupBy('weekday'),
            'rooms' => Room::query()->orderBy('sort_order')->get(),
            'exceptions' => ScheduleException::query()
                ->with(['user', 'room'])
                ->where('ends_at', '>=', now())
                ->orderBy('starts_at')
                ->limit(50)
                ->get(),
            'exceptionTypes' => ScheduleExceptionType::cases(),
            'dentists' => User::query()->role(UserRole::Dentist->value)->where('is_active', true)->orderBy('name')->get(),
            'professionalTurns' => ProfessionalSchedule::query()->with(['user', 'room'])->orderBy('weekday')->orderBy('start_time')->get(),
        ];
    }
}; ?>

<div>
    <x-page-header title="Horarios" subtitle="Horario de la clínica, sillones, feriados y horario por profesional." back="{{ route('settings.index') }}" />

    @if (session('status'))
        <p class="mb-4 rounded-lg border border-line bg-card px-4 py-3 text-sm text-ink" role="status">{{ session('status') }}</p>
    @endif

    <div class="grid gap-5 nav:grid-cols-2">
        {{-- Horario de la clínica --}}
        <section aria-labelledby="clinic-hours-title" class="card space-y-4 p-5">
            <h2 id="clinic-hours-title" class="font-bold text-ink">Horario de la clínica</h2>

            @if ($turnsByDay->isEmpty())
                <x-empty-state icon="ph-clock" title="Sin horario de atención">Agrega al menos un turno para poder agendar.</x-empty-state>
            @else
                <ul class="divide-y divide-line">
                    @foreach ($weekdays as $day => $label)
                        @continue(! $turnsByDay->has($day))
                        <li class="py-2">
                            <p class="text-sm font-semibold text-ink">{{ $label }}</p>
                            <ul class="mt-1 space-y-1">
                                @foreach ($turnsByDay[$day] as $turn)
                                    <li class="flex items-center justify-between gap-3 text-sm text-ink-2">
                                        <span class="tabular-nums">{{ substr($turn->start_time, 0, 5) }} – {{ substr($turn->end_time, 0, 5) }}</span>
                                        <button type="button" wire:click="deleteTurn({{ $turn->id }})" wire:confirm="¿Eliminar este turno?" class="btn-ghost text-sm">Eliminar</button>
                                    </li>
                                @endforeach
                            </ul>
                        </li>
                    @endforeach
                </ul>
            @endif

            <form wire:submit="addTurn" class="grid gap-3 border-t border-line pt-4 sm:grid-cols-2 nav:grid-cols-1" novalidate>
                <x-select name="turn_weekday" label="Día" wire:model="turn_weekday" :placeholder="null">
                    @foreach ($weekdays as $day => $label)
                        <option value="{{ $day }}">{{ $label }}</option>
                    @endforeach
                </x-select>
                <div class="grid grid-cols-2 gap-3">
                    <x-input name="turn_start" type="time" label="Inicio" wire:model="turn_start" />
                    <x-input name="turn_end" type="time" label="Fin" wire:model="turn_end" />
                </div>
                <div class="sm:col-span-2 nav:col-span-1">
                    <button type="submit" class="btn-primary" wire:loading.attr="disabled">Agregar turno</button>
                </div>
            </form>
        </section>

        {{-- Sillones --}}
        <section aria-labelledby="rooms-title" class="card space-y-4 p-5">
            <h2 id="rooms-title" class="font-bold text-ink">Sillones y consultorios</h2>

            @if ($rooms->isEmpty())
                <x-empty-state icon="ph-armchair" title="Sin sillones">Crea el primero para asignar citas.</x-empty-state>
            @else
                <ul class="divide-y divide-line">
                    @foreach ($rooms as $room)
                        <li class="flex items-center justify-between gap-3 py-2">
                            <span class="flex items-center gap-2 text-sm text-ink">
                                <span class="inline-block size-3 rounded-full" style="background: {{ $room->color }}" aria-hidden="true"></span>
                                {{ $room->name }}
                            </span>
                            <button type="button" wire:click="toggleRoom({{ $room->id }})" class="btn-ghost text-sm">{{ $room->is_active ? 'Desactivar' : 'Activar' }}</button>
                        </li>
                    @endforeach
                </ul>
            @endif

            <form wire:submit="addRoom" class="grid gap-3 border-t border-line pt-4 sm:grid-cols-[1fr_auto] nav:grid-cols-1" novalidate>
                <x-input name="room_name" label="Nombre" wire:model="room_name" maxlength="60" />
                <x-input name="room_color" type="color" label="Color" wire:model="room_color" class="h-10 w-16 p-1" />
                <div class="sm:col-span-2 nav:col-span-1">
                    <button type="submit" class="btn-primary" wire:loading.attr="disabled">Agregar sillón</button>
                </div>
            </form>
        </section>

        {{-- Excepciones --}}
        <section aria-labelledby="exceptions-title" class="card space-y-4 p-5 nav:col-span-2">
            <h2 id="exceptions-title" class="font-bold text-ink">Feriados, vacaciones y bloqueos</h2>

            @if ($exceptions->isEmpty())
                <p class="text-sm text-mute">No hay excepciones vigentes ni próximas.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[560px] text-left text-sm">
                        <thead class="text-xs uppercase tracking-wide text-mute">
                            <tr>
                                <th scope="col" class="px-3 py-2 font-medium">Tipo</th>
                                <th scope="col" class="px-3 py-2 font-medium">Desde</th>
                                <th scope="col" class="px-3 py-2 font-medium">Hasta</th>
                                <th scope="col" class="px-3 py-2 font-medium">Alcance</th>
                                <th scope="col" class="px-3 py-2 font-medium">Motivo</th>
                                <th scope="col" class="px-3 py-2"><span class="sr-only">Acciones</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($exceptions as $exception)
                                <tr class="border-t border-line">
                                    <td class="px-3 py-2">{{ $exception->type->label() }}</td>
                                    <td class="px-3 py-2 tabular-nums">{{ ClinicClock::toLocal($exception->starts_at)->format('d/m/Y H:i') }}</td>
                                    <td class="px-3 py-2 tabular-nums">{{ ClinicClock::toLocal($exception->ends_at)->format('d/m/Y H:i') }}</td>
                                    <td class="px-3 py-2">{{ $exception->user?->name ?? $exception->room?->name ?? 'Toda la clínica' }}</td>
                                    <td class="px-3 py-2">{{ $exception->reason }}</td>
                                    <td class="px-3 py-2 text-right">
                                        <button type="button" wire:click="deleteException({{ $exception->id }})" wire:confirm="¿Eliminar esta excepción?" class="btn-ghost text-sm">Eliminar</button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <form wire:submit="addException" class="grid gap-3 border-t border-line pt-4 sm:grid-cols-2 nav:grid-cols-4" novalidate>
                <x-select name="exc_type" label="Tipo" wire:model="exc_type" :placeholder="null">
                    @foreach ($exceptionTypes as $type)
                        <option value="{{ $type->value }}">{{ $type->label() }}</option>
                    @endforeach
                </x-select>
                <x-input name="exc_date" type="date" label="Fecha" wire:model="exc_date" />
                <x-input name="exc_date_end" type="date" label="Hasta (opcional)" wire:model="exc_date_end" />
                <x-input name="exc_reason" label="Motivo" wire:model="exc_reason" maxlength="150" />
                <label class="flex items-center gap-2 text-sm text-ink sm:col-span-2 nav:col-span-1">
                    <input type="checkbox" wire:model.live="exc_all_day" class="size-4">
                    Todo el día
                </label>
                @unless ($exc_all_day)
                    <x-input name="exc_start" type="time" label="Inicio" wire:model="exc_start" />
                    <x-input name="exc_end" type="time" label="Fin" wire:model="exc_end" />
                @endunless
                <x-select name="exc_user_id" label="Profesional (opcional)" wire:model="exc_user_id">
                    @foreach ($dentists as $dentist)
                        <option value="{{ $dentist->id }}">{{ $dentist->name }}</option>
                    @endforeach
                </x-select>
                <x-select name="exc_room_id" label="Sillón (opcional)" wire:model="exc_room_id">
                    @foreach ($rooms as $room)
                        <option value="{{ $room->id }}">{{ $room->name }}</option>
                    @endforeach
                </x-select>
                <div class="sm:col-span-2 nav:col-span-4">
                    <button type="submit" class="btn-primary" wire:loading.attr="disabled">Registrar excepción</button>
                </div>
            </form>
        </section>

        {{-- Horario por profesional --}}
        <section aria-labelledby="pro-title" class="card space-y-4 p-5 nav:col-span-2">
            <h2 id="pro-title" class="font-bold text-ink">Horario por profesional</h2>

            @if ($professionalTurns->isEmpty())
                <p class="text-sm text-mute">Ningún profesional tiene horario propio: se usa el horario de la clínica.</p>
            @else
                <ul class="divide-y divide-line">
                    @foreach ($professionalTurns as $turn)
                        <li class="flex flex-wrap items-center justify-between gap-2 py-2 text-sm text-ink">
                            <span>{{ $turn->user?->name }} · {{ $weekdays[$turn->weekday] ?? '' }} {{ substr($turn->start_time, 0, 5) }}–{{ substr($turn->end_time, 0, 5) }} · {{ $turn->room?->name ?? 'Sin sillón fijo' }}</span>
                            <button type="button" wire:click="deleteProfessionalTurn({{ $turn->id }})" wire:confirm="¿Eliminar este horario?" class="btn-ghost text-sm">Eliminar</button>
                        </li>
                    @endforeach
                </ul>
            @endif

            @if ($dentists->isEmpty())
                <p class="text-sm text-mute">Primero crea un usuario con rol odontólogo en Equipo.</p>
            @else
                <form wire:submit="addProfessionalTurn" class="grid gap-3 border-t border-line pt-4 sm:grid-cols-2 nav:grid-cols-5" novalidate>
                    <x-select name="pro_user_id" label="Profesional" wire:model="pro_user_id" placeholder="Elige">
                        @foreach ($dentists as $dentist)
                            <option value="{{ $dentist->id }}">{{ $dentist->name }}</option>
                        @endforeach
                    </x-select>
                    <x-select name="pro_weekday" label="Día" wire:model="pro_weekday" :placeholder="null">
                        @foreach ($weekdays as $day => $label)
                            <option value="{{ $day }}">{{ $label }}</option>
                        @endforeach
                    </x-select>
                    <x-input name="pro_start" type="time" label="Inicio" wire:model="pro_start" />
                    <x-input name="pro_end" type="time" label="Fin" wire:model="pro_end" />
                    <x-select name="pro_room_id" label="Sillón" wire:model="pro_room_id">
                        @foreach ($rooms as $room)
                            <option value="{{ $room->id }}">{{ $room->name }}</option>
                        @endforeach
                    </x-select>
                    <div class="sm:col-span-2 nav:col-span-5">
                        <button type="submit" class="btn-primary" wire:loading.attr="disabled">Agregar horario</button>
                    </div>
                </form>
            @endif
        </section>
    </div>
</div>

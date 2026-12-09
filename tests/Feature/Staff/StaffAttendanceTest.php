<?php

use App\Enums\AttendanceKind;
use App\Enums\UserRole;
use App\Models\ActivityJournalEntry;
use App\Models\AttendanceEvent;
use App\Models\Clinic;
use App\Models\User;
use App\Services\Staff\StaffAttendanceService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\Permissions\StaffPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(StaffPermissionsSeeder::class);
    Carbon::setTestNow(Carbon::parse('2026-12-04 18:00:00', 'America/Lima'));
    $this->admin = User::query()->where('email', 'admin@consultorio.test')->firstOrFail();
    $this->actingAs($this->admin);
    $this->att = app(StaffAttendanceService::class);
    $this->ana = User::factory()->create(['clinic_id' => 1, 'name' => 'Ana Quispe'])->assignRole(UserRole::Dentist->value);
    $this->luis = User::factory()->create(['clinic_id' => 1, 'name' => 'Luis Rojas'])->assignRole(UserRole::Assistant->value);
});

afterEach(fn () => Carbon::setTestNow());

function lima(string $ymdHi): CarbonImmutable
{
    return CarbonImmutable::parse($ymdHi, 'America/Lima');
}

// --- Marcación ---------------------------------------------------------------

test('marcar entrada guarda en UTC, el autor sale de la sesión y alimenta el diario', function () {
    $event = $this->att->clock($this->ana->id, AttendanceKind::In, $this->admin, lima('2026-12-04 08:00'), ' Llegó temprano ');

    expect($event->clinic_id)->toBe(1)
        ->and($event->created_by)->toBe($this->admin->id)
        ->and($event->note)->toBe('Llegó temprano')
        ->and($event->at->format('Y-m-d H:i'))->toBe('2026-12-04 13:00');

    $entry = ActivityJournalEntry::query()->sole();
    expect($entry->event_type)->toBe('staff_attendance.clocked')
        ->and($entry->actor_id)->toBe($this->admin->id)
        ->and($entry->source_entity_id)->toBe($event->id)
        ->and($entry->payload['user_id'])->toBe($this->ana->id)
        ->and($entry->payload['kind'])->toBe('in');
});

test('dos marcaciones seguidas del mismo tipo se rechazan', function () {
    $this->att->clock($this->ana->id, AttendanceKind::In, $this->admin);
    expect(fn () => $this->att->clock($this->ana->id, AttendanceKind::In, $this->admin))->toThrow(ValidationException::class);

    $this->att->clock($this->ana->id, AttendanceKind::Out, $this->admin);
    expect(fn () => $this->att->clock($this->ana->id, AttendanceKind::Out, $this->admin))->toThrow(ValidationException::class);
    // Con el reloj congelado, entrada/salida/entrada al mismo instante siguen alternando bien.
    expect($this->att->clock($this->ana->id, AttendanceKind::In, $this->admin)->kind)->toBe(AttendanceKind::In);
});

test('la alternancia es por posición: una marcación con hora pasada no puede romperla', function () {
    $this->att->clock($this->ana->id, AttendanceKind::In, $this->admin, lima('2026-12-04 08:00'));
    $this->att->clock($this->ana->id, AttendanceKind::Out, $this->admin, lima('2026-12-04 13:00'));

    // Salida a las 10:00: la anterior es entrada (ok) pero la siguiente es salida → rechazo.
    expect(fn () => $this->att->clock($this->ana->id, AttendanceKind::Out, $this->admin, lima('2026-12-04 10:00')))
        ->toThrow(ValidationException::class);
    // Entrada a las 07:00: la siguiente es entrada → rechazo.
    expect(fn () => $this->att->clock($this->ana->id, AttendanceKind::In, $this->admin, lima('2026-12-04 07:00')))
        ->toThrow(ValidationException::class);
    // Salida a las 06:00 (sin anterior, siguiente entrada) → permitida.
    expect($this->att->clock($this->ana->id, AttendanceKind::Out, $this->admin, lima('2026-12-04 06:00'))->kind)->toBe(AttendanceKind::Out);
});

test('una hora más de 5 minutos en el futuro se rechaza', function () {
    expect(fn () => $this->att->clock($this->ana->id, AttendanceKind::In, $this->admin, lima('2026-12-04 18:06')))
        ->toThrow(ValidationException::class);
    expect($this->att->clock($this->ana->id, AttendanceKind::In, $this->admin, lima('2026-12-04 18:04'))->kind)->toBe(AttendanceKind::In);
});

test('no se puede marcar a alguien de otra clínica', function () {
    $other = Clinic::query()->create(['trade_name' => 'Otra clínica']);
    $stranger = User::factory()->create(['clinic_id' => $other->id]);

    expect(fn () => $this->att->clock($stranger->id, AttendanceKind::In, $this->admin))->toThrow(ValidationException::class);
    expect(AttendanceEvent::query()->withoutGlobalScopes()->count())->toBe(0);
});

test('las marcaciones no se editan ni se borran', function () {
    $event = $this->att->clock($this->ana->id, AttendanceKind::In, $this->admin);

    expect(fn () => $event->update(['note' => 'x']))->toThrow(LogicException::class);
    expect(fn () => $event->delete())->toThrow(LogicException::class);
});

// --- Estado y listado --------------------------------------------------------

test('estado actual: fuera sin marcaciones, dentro desde la última entrada', function () {
    expect($this->att->status($this->ana->id))->toMatchArray(['state' => AttendanceKind::Out, 'since' => null]);

    $this->att->clock($this->ana->id, AttendanceKind::In, $this->admin, lima('2026-12-04 08:00'));
    $status = $this->att->status($this->ana->id);
    expect($status['state'])->toBe(AttendanceKind::In)->and($status['since']->format('H:i'))->toBe('13:00');

    $this->att->clock($this->ana->id, AttendanceKind::Out, $this->admin, lima('2026-12-04 12:00'));
    expect($this->att->status($this->ana->id)['state'])->toBe(AttendanceKind::Out);
});

test('el listado del día usa la ventana de Lima [00:00, 00:00 siguiente)', function () {
    $this->att->clock($this->ana->id, AttendanceKind::In, $this->admin, lima('2026-12-03 23:30'));
    $this->att->clock($this->ana->id, AttendanceKind::Out, $this->admin, lima('2026-12-04 00:00'));
    $this->att->clock($this->luis->id, AttendanceKind::In, $this->admin, lima('2026-12-04 09:00'));

    expect($this->att->events(null, '2026-12-03')->pluck('kind')->all())->toBe([AttendanceKind::In])
        ->and($this->att->events(null, '2026-12-04')->count())->toBe(2)
        ->and($this->att->events($this->luis->id, '2026-12-04')->count())->toBe(1);
});

test('miembros: solo activos de la clínica, por nombre', function () {
    User::factory()->create(['clinic_id' => 1, 'name' => 'Inactivo', 'is_active' => false]);

    $names = $this->att->members()->pluck('name')->all();
    expect($names)->toContain('Ana Quispe', 'Luis Rojas')->not->toContain('Inactivo');
    expect($names)->toBe(collect($names)->sort()->values()->all());
});

// --- Reporte diario ----------------------------------------------------------

test('reporte: suma pares entrada→salida por persona y marca quien sigue dentro', function () {
    $this->att->clock($this->ana->id, AttendanceKind::In, $this->admin, lima('2026-12-04 08:00'));
    $this->att->clock($this->ana->id, AttendanceKind::Out, $this->admin, lima('2026-12-04 12:30'));
    $this->att->clock($this->ana->id, AttendanceKind::In, $this->admin, lima('2026-12-04 14:00'));
    $this->att->clock($this->ana->id, AttendanceKind::Out, $this->admin, lima('2026-12-04 17:00'));
    $this->att->clock($this->luis->id, AttendanceKind::In, $this->admin, lima('2026-12-04 16:00'));

    $report = $this->att->dailyReport('2026-12-04');

    expect($report)->toBe([
        ['user_id' => $this->ana->id, 'full_name' => 'Ana Quispe', 'seconds' => 27000, 'open' => false],
        ['user_id' => $this->luis->id, 'full_name' => 'Luis Rojas', 'seconds' => 2 * 3600, 'open' => true],
    ]);
});

test('reporte: una jornada que cruza la medianoche se recorta a cada día', function () {
    $this->att->clock($this->ana->id, AttendanceKind::In, $this->admin, lima('2026-12-03 22:00'));
    $this->att->clock($this->ana->id, AttendanceKind::Out, $this->admin, lima('2026-12-04 02:00'));

    expect($this->att->dailyReport('2026-12-03')[0])->toMatchArray(['seconds' => 2 * 3600, 'open' => false])
        ->and($this->att->dailyReport('2026-12-04')[0])->toMatchArray(['seconds' => 2 * 3600, 'open' => false]);
});

test('reporte: una entrada abierta de días anteriores aparece hoy y acumula hasta ahora', function () {
    $this->att->clock($this->ana->id, AttendanceKind::In, $this->admin, lima('2026-12-02 20:00'));

    // Día intermedio completo (24 h) y hoy hasta las 18:00.
    expect($this->att->dailyReport('2026-12-03')[0])->toMatchArray(['seconds' => 24 * 3600, 'open' => true])
        ->and($this->att->dailyReport('2026-12-04')[0])->toMatchArray(['seconds' => 18 * 3600, 'open' => true]);
});

test('reporte: un día pasado sin marcaciones de cierre posteriores no cuenta como abierto si ya se cerró', function () {
    $this->att->clock($this->ana->id, AttendanceKind::In, $this->admin, lima('2026-12-01 08:00'));
    $this->att->clock($this->ana->id, AttendanceKind::Out, $this->admin, lima('2026-12-01 16:00'));

    expect($this->att->dailyReport('2026-12-01'))->toBe([
        ['user_id' => $this->ana->id, 'full_name' => 'Ana Quispe', 'seconds' => 8 * 3600, 'open' => false],
    ])->and($this->att->dailyReport('2026-12-02'))->toBe([]);
});

// --- Permisos y pantalla -----------------------------------------------------

test('los cuatro roles existentes leen y marcan asistencia', function () {
    foreach (UserRole::cases() as $role) {
        $user = User::factory()->create(['clinic_id' => 1])->assignRole($role->value);
        expect($user->can('staff_attendance.read'))->toBeTrue()->and($user->can('staff_attendance.write'))->toBeTrue();
    }
});

test('sin permiso no se abre la pantalla', function () {
    $user = User::factory()->create(['clinic_id' => 1]);
    $this->actingAs($user)->get(route('staff-attendance.index'))->assertForbidden();
});

test('la pantalla marca entrada y salida, muestra el día y el reporte', function () {
    $this->actingAs($this->luis);
    $this->get(route('staff-attendance.index'))->assertOk()->assertSee('Asistencia del personal')->assertSee('No hay marcaciones este día.');

    Volt::test('pages.staff-attendance.index')
        ->call('punch', 'in')
        ->assertHasErrors('user_id')
        ->set('user_id', (string) $this->ana->id)
        ->set('note', 'Turno mañana')
        ->call('punch', 'in')
        ->assertHasNoErrors()
        ->assertSee('Entrada registrada: Ana Quispe a las 18:00.')
        ->assertSee('Turno mañana')
        ->assertSee('(sigue dentro)')
        ->call('punch', 'in')
        ->assertHasErrors('kind')
        ->set('day', '2026-12-01')
        ->assertSee('No hay marcaciones este día.');

    $event = AttendanceEvent::query()->sole();
    expect($event->created_by)->toBe($this->luis->id)->and($event->user_id)->toBe($this->ana->id);
});

test('un día imposible en la URL vuelve a hoy sin romper la página', function () {
    $this->get(route('staff-attendance.index', ['dia' => '2026-02-31']))->assertOk()->assertSee('Marcaciones de hoy');
    $this->get(route('staff-attendance.index', ['dia' => 'abc']))->assertOk()->assertSee('Marcaciones de hoy');
});

test('borrar de verdad a quien registró marcaciones está bloqueado (no se pierden en cascada)', function () {
    $this->att->clock($this->ana->id, AttendanceKind::In, $this->admin);

    expect(fn () => $this->luis->forceDelete())->not->toThrow(Throwable::class);
    expect(fn () => $this->ana->forceDelete())->toThrow(QueryException::class);
    expect(AttendanceEvent::query()->count())->toBe(1);
});

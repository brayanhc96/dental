<?php

use App\Enums\StaffTaskPriority;
use App\Enums\StaffTaskStatus;
use App\Enums\UserRole;
use App\Models\Clinic;
use App\Models\StaffTask;
use App\Models\User;
use App\Services\Staff\StaffTaskService;
use Carbon\Carbon;
use Database\Seeders\Permissions\StaffPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(StaffPermissionsSeeder::class);
    Carbon::setTestNow(Carbon::parse('2026-12-04 10:00:00', 'America/Lima'));
    $this->admin = User::query()->where('email', 'admin@consultorio.test')->firstOrFail();
    $this->actingAs($this->admin);
    $this->tasks = app(StaffTaskService::class);
});

afterEach(fn () => Carbon::setTestNow());

function staffMember(UserRole $role, array $attrs = []): User
{
    return User::factory()->create(['clinic_id' => 1, ...$attrs])->assignRole($role->value);
}

// --- Alta y validación -----------------------------------------------------

test('crear una tarea la deja abierta, prioridad normal y con autor', function () {
    $task = $this->tasks->create(['title' => '  Llamar a la paciente  ', 'details' => ' '], $this->admin);

    expect($task->status)->toBe(StaffTaskStatus::Open)
        ->and($task->priority)->toBe(StaffTaskPriority::Normal)
        ->and($task->title)->toBe('Llamar a la paciente')
        ->and($task->details)->toBeNull()
        ->and($task->created_by)->toBe($this->admin->id)
        ->and($task->clinic_id)->toBe(1)
        ->and($task->completed_at)->toBeNull();
});

test('el título es obligatorio y máximo 200; prioridad y estado se validan', function () {
    expect(fn () => $this->tasks->create(['title' => '   '], $this->admin))->toThrow(ValidationException::class);
    expect(fn () => $this->tasks->create(['title' => str_repeat('a', 201)], $this->admin))->toThrow(ValidationException::class);
    expect(fn () => $this->tasks->create(['title' => 'x', 'priority' => 'urgent'], $this->admin))->toThrow(ValidationException::class);
    expect(fn () => $this->tasks->create(['title' => 'x', 'status' => 'done'], $this->admin))->toThrow(ValidationException::class);
    expect(fn () => $this->tasks->create(['title' => 'x', 'details' => str_repeat('a', 5001)], $this->admin))->toThrow(ValidationException::class);
});

test('no se puede asignar a alguien de otra clínica', function () {
    $other = Clinic::query()->create(['trade_name' => 'Otra clínica']);
    $stranger = User::factory()->create(['clinic_id' => $other->id]);

    expect(fn () => $this->tasks->create(['title' => 'x', 'assignee_id' => $stranger->id], $this->admin))
        ->toThrow(ValidationException::class);
});

// --- Máquina de estados ----------------------------------------------------

test('tomar una tarea sin responsable la asigna a quien la toma', function () {
    $dentist = staffMember(UserRole::Dentist);
    $task = $this->tasks->create(['title' => 'Preparar kit de implantes'], $this->admin);

    $task = $this->tasks->update($task, ['status' => 'claimed'], $dentist);

    expect($task->status)->toBe(StaffTaskStatus::Claimed)->and($task->assignee_id)->toBe($dentist->id);
});

test('tomar una tarea ya asignada conserva el responsable', function () {
    $assistant = staffMember(UserRole::Assistant);
    $task = $this->tasks->create(['title' => 'x', 'assignee_id' => $assistant->id], $this->admin);

    $task = $this->tasks->update($task, ['status' => 'claimed'], $this->admin);

    expect($task->assignee_id)->toBe($assistant->id);
});

test('volver a abierta la deja sin responsable; hecha registra la hora de cierre', function () {
    $task = $this->tasks->create(['title' => 'x'], $this->admin);
    $task = $this->tasks->update($task, ['status' => 'claimed'], $this->admin);
    $task = $this->tasks->update($task, ['status' => 'open'], $this->admin);
    expect($task->assignee_id)->toBeNull();

    $task = $this->tasks->update($task, ['status' => 'done'], $this->admin);
    expect($task->status)->toBe(StaffTaskStatus::Done)
        ->and($task->completed_at?->equalTo(Carbon::now()))->toBeTrue();
});

test('hecha es final; cancelada solo puede reabrirse', function () {
    $done = $this->tasks->create(['title' => 'a'], $this->admin);
    $done = $this->tasks->update($done, ['status' => 'done'], $this->admin);
    foreach (['open', 'claimed', 'cancelled'] as $to) {
        expect(fn () => $this->tasks->update($done, ['status' => $to], $this->admin))->toThrow(ValidationException::class);
    }

    $cancelled = $this->tasks->create(['title' => 'b'], $this->admin);
    $cancelled = $this->tasks->update($cancelled, ['status' => 'cancelled'], $this->admin);
    expect(fn () => $this->tasks->update($cancelled, ['status' => 'done'], $this->admin))->toThrow(ValidationException::class);
    expect(fn () => $this->tasks->update($cancelled, ['status' => 'claimed'], $this->admin))->toThrow(ValidationException::class);
    expect($this->tasks->update($cancelled, ['status' => 'open'], $this->admin)->status)->toBe(StaffTaskStatus::Open);
});

test('el mismo estado no es una transición y la edición de campos funciona', function () {
    $task = $this->tasks->create(['title' => 'x', 'due_date' => '2026-12-10'], $this->admin);

    $task = $this->tasks->update($task, ['status' => 'open', 'title' => 'Nuevo título', 'priority' => 'high', 'due_date' => null], $this->admin);

    expect($task->status)->toBe(StaffTaskStatus::Open)
        ->and($task->title)->toBe('Nuevo título')
        ->and($task->priority)->toBe(StaffTaskPriority::High)
        ->and($task->due_date)->toBeNull();
});

// --- Listado, filtros y orden ----------------------------------------------

test('orden: pendientes por fecha límite (sin fecha al final), luego las hechas', function () {
    $noDue = $this->tasks->create(['title' => 'sin fecha'], $this->admin);
    $late = $this->tasks->create(['title' => 'tarde', 'due_date' => '2026-12-20'], $this->admin);
    $soon = $this->tasks->create(['title' => 'pronto', 'due_date' => '2026-12-05'], $this->admin);
    $done = $this->tasks->create(['title' => 'hecha', 'due_date' => '2026-12-01'], $this->admin);
    $this->tasks->update($done, ['status' => 'done'], $this->admin);

    expect($this->tasks->list()->pluck('id')->all())->toBe([$soon->id, $late->id, $noDue->id, $done->id]);
});

test('filtros por estado, responsable y fecha límite hasta (inclusive)', function () {
    $dentist = staffMember(UserRole::Dentist);
    $a = $this->tasks->create(['title' => 'a', 'assignee_id' => $dentist->id, 'due_date' => '2026-12-05'], $this->admin);
    $b = $this->tasks->create(['title' => 'b', 'due_date' => '2026-12-06'], $this->admin);
    $this->tasks->update($b, ['status' => 'cancelled'], $this->admin);

    expect($this->tasks->list(['status' => 'cancelled'])->pluck('id')->all())->toBe([$b->id])
        ->and($this->tasks->list(['assignee_id' => $dentist->id])->pluck('id')->all())->toBe([$a->id])
        ->and($this->tasks->list(['due_before' => '2026-12-05'])->pluck('id')->all())->toBe([$a->id])
        ->and($this->tasks->list(['due_before' => '2026-12-06'])->total())->toBe(2);
});

test('pagina de 20 en 20 y no ve tareas de otra clínica', function () {
    foreach (range(1, 21) as $i) {
        $this->tasks->create(['title' => "t$i"], $this->admin);
    }
    $other = Clinic::query()->create(['trade_name' => 'Otra clínica']);
    StaffTask::query()->forceCreate(['title' => 'ajena', 'clinic_id' => $other->id, 'status' => 'open', 'priority' => 'normal']);

    $page = $this->tasks->list();
    expect($page->total())->toBe(21)->and($page->count())->toBe(20)->and($page->lastPage())->toBe(2);
});

test('vencida: fecha límite pasada y sin cerrar', function () {
    $task = $this->tasks->create(['title' => 'x', 'due_date' => '2026-12-03'], $this->admin);
    expect($task->isOverdue('2026-12-04'))->toBeTrue()->and($task->isOverdue('2026-12-03'))->toBeFalse();

    $task = $this->tasks->update($task, ['status' => 'done'], $this->admin);
    expect($task->isOverdue('2026-12-04'))->toBeFalse();
});

// --- Permisos y pantalla ---------------------------------------------------

test('los cuatro roles existentes leen y escriben el tablero', function () {
    foreach (UserRole::cases() as $role) {
        $user = staffMember($role);
        expect($user->can('staff_tasks.read'))->toBeTrue()->and($user->can('staff_tasks.write'))->toBeTrue();
    }
});

test('sin permiso no se abre la pantalla', function () {
    $user = User::factory()->create(['clinic_id' => 1]);
    $this->actingAs($user)->get(route('staff-tasks.index'))->assertForbidden();
});

test('la pantalla crea, cambia de estado, filtra y elimina', function () {
    $recep = staffMember(UserRole::Receptionist, ['name' => 'Rosa Recepción']);
    $this->actingAs($recep);

    $this->get(route('staff-tasks.index'))->assertOk()->assertSee('Tareas del equipo')->assertSee('No hay tareas');

    Volt::test('pages.staff-tasks.index')
        ->call('openCreate')
        ->set('title', 'Confirmar cita del sábado')
        ->set('priority', 'high')
        ->set('due_date', '2026-12-03')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Confirmar cita del sábado')
        ->assertSee('Alta');

    $task = StaffTask::query()->sole();

    Volt::test('pages.staff-tasks.index')
        ->call('setStatus', $task->id, 'claimed')
        ->assertHasNoErrors()
        ->assertSee('Rosa Recepción')
        ->set('status', 'done')
        ->assertSee('No hay tareas')
        ->set('status', 'claimed')
        ->assertSee('Confirmar cita del sábado')
        ->call('setStatus', $task->id, 'done')
        ->call('setStatus', $task->id, 'open')
        ->assertHasErrors('task_status');

    expect($task->refresh()->status)->toBe(StaffTaskStatus::Done);

    Volt::test('pages.staff-tasks.index')->call('deleteTask', $task->id);
    expect(StaffTask::query()->count())->toBe(0);
});

test('el título vacío muestra error en la pantalla', function () {
    Volt::test('pages.staff-tasks.index')
        ->call('openCreate')
        ->call('save')
        ->assertHasErrors('title');
});

test('el cambio de estado usa la fila vigente, no una copia vieja', function () {
    $task = $this->tasks->create(['title' => 'x'], $this->admin);
    $stale = StaffTask::query()->findOrFail($task->id);
    $this->tasks->update($task, ['status' => 'done'], $this->admin);

    // La copia vieja aún dice «abierta», pero la tarea ya está hecha (final).
    expect(fn () => $this->tasks->update($stale, ['status' => 'cancelled'], $this->admin))->toThrow(ValidationException::class);
    expect($task->refresh()->status)->toBe(StaffTaskStatus::Done);
});

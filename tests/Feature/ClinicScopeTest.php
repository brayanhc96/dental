<?php

use App\Models\AuditLog;
use App\Models\Clinic;
use App\Models\User;

test('la migración deja el consultorio 1', function () {
    $clinic = Clinic::query()->find(1);

    expect($clinic)->not->toBeNull()
        ->and($clinic->trade_name)->toBe('Consultorio')
        ->and($clinic->timezone)->toBe('America/Lima')
        ->and($clinic->currency)->toBe('PEN');
});

test('un usuario solo ve la gente y la auditoría de su clínica', function () {
    $local = User::factory()->create();
    $this->actingAs($local);

    $other = Clinic::query()->create(['trade_name' => 'Otra clínica']);
    $foreign = User::factory()->create([
        'clinic_id' => $other->id,
        'email' => 'otro@consultorio.test',
    ]);

    $log = new AuditLog([
        'actor_type' => 'user',
        'user_id' => $foreign->id,
        'action' => 'auth.login',
    ]);
    $log->clinic_id = $other->id;
    $log->save();

    expect(User::query()->pluck('email'))->not->toContain('otro@consultorio.test')
        ->and(User::query()->whereKey($local->id)->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'auth.login')->exists())->toBeFalse()
        ->and(AuditLog::withoutGlobalScope('clinic')->where('clinic_id', $other->id)->exists())->toBeTrue();
});

test('al crear un usuario autenticado hereda la clínica', function () {
    $local = User::factory()->create();
    $this->actingAs($local);

    $created = User::factory()->create(['email' => 'nuevo@consultorio.test', 'clinic_id' => null]);

    expect($created->clinic_id)->toBe($local->clinic_id);
});

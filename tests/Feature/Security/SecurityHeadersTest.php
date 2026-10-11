<?php

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Patient;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

test('las respuestas web incluyen cabeceras de seguridad', function () {
    $response = $this->get(route('login'));

    $response->assertOk()
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
});

test('la ficha de paciente audita patients.viewed', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $user = User::factory()->create()->assignRole(UserRole::Admin->value);
    $patient = Patient::factory()->create();

    $this->actingAs($user)
        ->get(route('patients.show', $patient))
        ->assertOk();

    expect(AuditLog::query()->where('action', 'patients.viewed')->where('auditable_id', $patient->id)->exists())->toBeTrue();
});

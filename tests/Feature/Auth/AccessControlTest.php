<?php

use App\Enums\UserRole;
use App\Models\Patient;
use App\Models\TrustedDevice;
use App\Models\User;
use App\Services\TrustedDevices;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Hash;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('al quinto fallo el siguiente intento espera 10 minutos', function () {
    $user = User::factory()->create();

    for ($attempt = 0; $attempt < 5; $attempt++) {
        Volt::test('pages.auth.login')
            ->set('form.email', $user->email)
            ->set('form.password', 'mala-clave')
            ->call('login')
            ->assertHasErrors(['form.email']);
    }

    Volt::test('pages.auth.login')
        ->set('form.email', $user->email)
        ->set('form.password', 'mala-clave')
        ->call('login')
        ->assertHasErrors(['form.email' => 'Demasiados intentos. Vuelve a intentarlo en 10 minutos.']);
});

test('una cuenta inactiva no entra', function () {
    $user = User::factory()->create();
    $user->forceFill(['is_active' => false])->save();

    Volt::test('pages.auth.login')
        ->set('form.email', $user->email)
        ->set('form.password', 'password')
        ->call('login')
        ->assertHasErrors(['form.email']);

    $this->assertGuest();
});

test('recepción no ve la historia hasta recibir el permiso directo', function () {
    $patient = Patient::factory()->create();
    $user = User::factory()->create()->assignRole(UserRole::Receptionist->value);
    $this->actingAs($user);

    $this->get(route('patients.clinical', $patient))->assertForbidden();

    $user->givePermissionTo('clinical.view');

    $this->get(route('patients.clinical', $patient))->assertOk();
});

test('el pin solo entra en una pc habilitada', function () {
    $user = User::factory()->create();
    $user->forceFill([
        'pin_hash' => Hash::make('1234'),
        'pin_set_at' => now(),
    ])->save();

    $this->post(route('login.pin'), [
        'email' => $user->email,
        'pin' => '1234',
    ])->assertSessionHasErrors('pin');

    $this->assertGuest();

    $this->actingAs($user);

    $token = app(TrustedDevices::class)->trust();

    auth()->logout();

    $this->withCookie('trusted_device', $token)
        ->post(route('login.pin'), [
            'email' => $user->email,
            'pin' => '0000',
        ])->assertSessionHasErrors('pin');

    $this->withCookie('trusted_device', $token)
        ->post(route('login.pin'), [
            'email' => $user->email,
            'pin' => '1234',
        ])->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
    expect(TrustedDevice::query()->whereNotNull('last_used_at')->exists())->toBeTrue();
});

test('la sesión dura 8 horas', function () {
    expect(config('session.lifetime'))->toBe(480);
});

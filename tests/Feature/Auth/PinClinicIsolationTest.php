<?php

use App\Models\Clinic;
use App\Models\User;
use App\Services\TrustedDevices;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('el pin no entra si el usuario es de otra clínica', function () {
    $local = User::factory()->create();
    $local->forceFill([
        'pin_hash' => Hash::make('1234'),
        'pin_set_at' => now(),
    ])->save();

    $otherClinic = Clinic::query()->create(['trade_name' => 'Remota']);
    $foreign = User::factory()->create([
        'clinic_id' => $otherClinic->id,
        'email' => 'foraneo@consultorio.test',
        'pin_hash' => Hash::make('5678'),
        'pin_set_at' => now(),
    ]);

    $this->actingAs($local);
    $token = app(TrustedDevices::class)->trust();
    auth()->logout();

    $this->withCookie('trusted_device', $token)
        ->post(route('login.pin'), [
            'email' => $foreign->email,
            'pin' => '5678',
        ])
        ->assertSessionHasErrors('pin');

    $this->assertGuest();
});

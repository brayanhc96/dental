<?php

use App\Models\User;

test('clinic ensure-demo-admin crea el admin demo', function () {
    $this->artisan('clinic:ensure-demo-admin')->assertSuccessful();

    $admin = User::query()
        ->withoutGlobalScopes()
        ->where('email', 'admin@consultorio.test')
        ->first();

    expect($admin)->not->toBeNull()
        ->and($admin->is_active)->toBeTrue();
});

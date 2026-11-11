<?php

use App\Models\MinsaFinding;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;

test('database seeder termina sin error y deja admin con permisos y catálogo MINSA', function () {
    $this->seed(DatabaseSeeder::class);

    $admin = User::query()->withoutGlobalScope('clinic')->where('email', 'admin@consultorio.test')->first();

    expect($admin)->not->toBeNull()
        ->and(Hash::check('password', (string) $admin->password))->toBeTrue()
        ->and($admin->hasRole('admin'))->toBeTrue()
        ->and($admin->can('patients.view'))->toBeTrue()
        ->and($admin->can('prescriptions.issue'))->toBeTrue();

    expect(Permission::query()->where('name', 'patients.view')->exists())->toBeTrue()
        ->and(MinsaFinding::query()->count())->toBeGreaterThanOrEqual(38);
});

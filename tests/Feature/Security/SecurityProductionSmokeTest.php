<?php

use Illuminate\Support\Facades\Artisan;

test('security production smoke pasa en entorno de tests', function () {
    expect(Artisan::call('security:production-smoke'))->toBe(0);
});

test('security production smoke falla si APP_DEBUG en producción', function () {
    config(['app.env' => 'production', 'app.debug' => true]);

    expect(Artisan::call('security:production-smoke'))->toBe(1);

    config(['app.env' => 'testing', 'app.debug' => true]);
});

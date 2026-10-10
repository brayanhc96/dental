<?php

use Illuminate\Support\Facades\Route;

test('las páginas de error web están en español', function (int $status, string $text) {
    config(['app.debug' => false]);

    Route::get('_test/error/'.$status, fn () => abort($status));

    $this->get('_test/error/'.$status)
        ->assertStatus($status)
        ->assertSee($text)
        ->assertDontSee('Server Error');
})->with([
    [403, 'No tienes permiso'],
    [404, 'No encontramos esa página'],
    [419, 'Tu sesión venció'],
    [429, 'Espera un momento'],
    [500, 'Ocurrió un error inesperado'],
]);

<?php

use App\Exceptions\DomainRuleException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::post('api/_test/validate', fn (Request $r) => $r->validate(['phone' => 'required', 'email' => 'required|email']));
    Route::post('api/_test/domain', fn () => throw new DomainRuleException('El horario se cruza con otra cita.', 'starts_at', 'slot_unavailable'));
    Route::get('api/_test/boom', fn () => throw new RuntimeException('detalle interno'));
});

it('responde 422 en español con errores por campo', function () {
    $this->postJson('api/_test/validate', ['email' => 'no-es-correo'])
        ->assertStatus(422)
        ->assertJsonPath('message', 'Revisa los datos enviados.')
        ->assertJsonValidationErrors(['phone', 'email'])
        ->assertDontSee('Unprocessable')
        ->assertDontSee('The ');
});

it('responde 409 con code estable en reglas de negocio', function () {
    $this->postJson('api/_test/domain')
        ->assertStatus(409)
        ->assertExactJson(['message' => 'El horario se cruza con otra cita.', 'code' => 'slot_unavailable']);
});

it('oculta la traza en errores inesperados de la API', function () {
    config(['app.debug' => true]); // ni siquiera en debug se filtra la traza

    $this->getJson('api/_test/boom')
        ->assertStatus(500)
        ->assertExactJson(['message' => 'Ocurrió un error inesperado. Inténtalo nuevamente.']);
});

it('muestra el login en español', function () {
    $this->get('/login')->assertOk()->assertSee('Ingresar')->assertDontSee('Log in')->assertDontSee('Sign in');
});

it('trabaja en UTC con MySQL', function () {
    expect(DB::selectOne('SELECT @@session.time_zone AS tz')->tz)->toBe('+00:00');
});

it('tiene todas las reglas de validación traducidas', function () {
    $en = require lang_path('en/validation.php');
    $es = require lang_path('es/validation.php');

    expect(array_diff(array_keys($en), array_keys($es), ['custom']))->toBeEmpty(); // `custom` es solo un ejemplo en en/
});

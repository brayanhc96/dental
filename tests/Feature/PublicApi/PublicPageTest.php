<?php

test('la página pública de reserva carga sin sesión y sin el layout del panel', function () {
    $this->get(route('public.booking'))
        ->assertOk()
        ->assertSee('Reserva tu cita')
        ->assertSee('reserva.js', false)
        ->assertDontSee('Cerrar sesión');
});

test('la API pública no responde a un origen no permitido aunque la página sea pública', function () {
    config(['public_api.allowed_origins' => ['https://www.consultorio.test']]);

    $this->withHeaders(['Origin' => 'https://malo.example'])
        ->getJson('/api/public/v1/services')
        ->assertStatus(403)
        ->assertJsonPath('code', 'origin_not_allowed');
});

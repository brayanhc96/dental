<?php

it('envía la raíz al inicio, que pide iniciar sesión', function () {
    $this->get('/')->assertRedirect('/inicio');
    $this->get('/inicio')->assertRedirect('/login');
});

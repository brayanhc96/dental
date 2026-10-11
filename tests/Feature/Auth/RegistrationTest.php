<?php

namespace Tests\Feature\Auth;

test('el registro público no está disponible', function () {
    $this->get('/register')->assertNotFound();
});

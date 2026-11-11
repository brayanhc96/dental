<?php

namespace Tests;

use App\Support\ClinicContext;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();

        ClinicContext::set(1);
    }

    protected function tearDown(): void
    {
        ClinicContext::clear();

        parent::tearDown();
    }
}

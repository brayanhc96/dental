<?php

namespace Tests;

use App\Support\ClinicContext;
use App\Support\MinsaCatalog;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();

        MinsaCatalog::clear();
        ClinicContext::set(1);
    }

    protected function tearDown(): void
    {
        ClinicContext::clear();

        parent::tearDown();
    }
}

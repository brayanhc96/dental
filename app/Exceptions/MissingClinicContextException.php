<?php

namespace App\Exceptions;

use RuntimeException;

class MissingClinicContextException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Queue jobs must declare a clinic_id before touching tenant data.');
    }
}

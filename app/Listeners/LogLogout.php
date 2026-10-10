<?php

namespace App\Listeners;

use App\Services\AuditLogger;
use Illuminate\Auth\Events\Logout;

class LogLogout
{
    public function __construct(private AuditLogger $audit) {}

    public function handle(Logout $event): void
    {
        if ($event->guard !== 'web') {
            return;
        }

        $this->audit->log('auth.logout');
    }
}

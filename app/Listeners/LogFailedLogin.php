<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Auth\Events\Failed;

class LogFailedLogin
{
    public function __construct(private AuditLogger $audit) {}

    public function handle(Failed $event): void
    {
        if ($event->guard !== 'web') {
            return;
        }

        $email = $event->credentials['email'] ?? null;

        $this->audit->log(
            'auth.login_failed',
            $event->user instanceof User ? $event->user : null,
            [],
            is_string($email) ? ['email' => $email] : [],
        );
    }
}

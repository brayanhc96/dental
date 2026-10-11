<?php

namespace App\Queue\Middleware;

use App\Exceptions\MissingClinicContextException;
use App\Support\ClinicContext;
use Closure;

class ApplyClinicContext
{
    /**
     * @param  Closure(object): mixed  $next
     */
    public function handle(object $job, Closure $next): mixed
    {
        $clinicId = $this->resolveClinicId($job);

        if ($clinicId === null) {
            throw new MissingClinicContextException;
        }

        $previous = ClinicContext::id();
        ClinicContext::set($clinicId);

        try {
            return $next($job);
        } finally {
            ClinicContext::set($previous);
        }
    }

    private function resolveClinicId(object $job): ?int
    {
        if (property_exists($job, 'clinicId') && is_numeric($job->clinicId)) {
            return (int) $job->clinicId;
        }

        return null;
    }
}

<?php

namespace App\Jobs;

use App\Queue\Middleware\ApplyClinicContext;
use App\Services\RecallService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class OpenDueRecallsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(public int $clinicId) {}

    /**
     * @return list<class-string|object>
     */
    public function middleware(): array
    {
        return [new ApplyClinicContext];
    }

    public function handle(RecallService $recalls): int
    {
        return $recalls->openDueForClinic($this->clinicId);
    }
}

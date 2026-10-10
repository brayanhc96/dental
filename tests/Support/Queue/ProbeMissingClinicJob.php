<?php

namespace Tests\Support\Queue;

use App\Queue\Middleware\ApplyClinicContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProbeMissingClinicJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new ApplyClinicContext];
    }

    public function handle(): void {}
}

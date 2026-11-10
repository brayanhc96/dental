<?php

namespace App\Jobs;

use App\Models\Patient;
use App\Queue\Middleware\ApplyClinicContext;
use App\Services\RecallService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class FlagRecallsOnPatientArchived implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        public int $clinicId,
        public int $patientId,
    ) {}

    /**
     * @return list<class-string|object>
     */
    public function middleware(): array
    {
        return [new ApplyClinicContext];
    }

    public function handle(RecallService $recalls): void
    {
        $patient = Patient::query()->find($this->patientId);
        if ($patient === null) {
            return;
        }

        $recalls->markNeedsReviewForPatient($patient);
    }
}

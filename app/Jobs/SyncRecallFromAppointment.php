<?php

namespace App\Jobs;

use App\Models\Appointment;
use App\Queue\Middleware\ApplyClinicContext;
use App\Services\RecallService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SyncRecallFromAppointment implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        public int $clinicId,
        public int $appointmentId,
        public string $action,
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
        $appointment = Appointment::query()->find($this->appointmentId);
        if ($appointment === null) {
            return;
        }

        match ($this->action) {
            'scheduled' => $recalls->autoLinkForAppointment($appointment),
            'completed' => $recalls->completeLinked($appointment),
            'cancelled' => $recalls->unlinkCancelled($appointment),
            default => null,
        };
    }
}

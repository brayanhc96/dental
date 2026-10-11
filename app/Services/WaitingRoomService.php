<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\DisplayScreen;
use App\Models\QueueCall;
use App\Models\Room;
use App\Support\ClinicClock;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WaitingRoomService
{
    public function __construct(
        private AppointmentBookingService $booking,
    ) {}

    public function recordCall(
        Appointment $appointment,
        ?DisplayScreen $displayScreen = null,
        bool $isRecall = false,
    ): QueueCall {
        return DB::transaction(function () use ($appointment, $displayScreen, $isRecall): QueueCall {
            $appointment = Appointment::query()->whereKey($appointment->id)->lockForUpdate()->firstOrFail();
            $roomId = $appointment->room_id;

            if ($roomId === null) {
                throw ValidationException::withMessages([
                    'room_id' => 'La cita no tiene consultorio asignado.',
                ]);
            }

            return QueueCall::query()->create([
                'clinic_id' => $appointment->clinic_id,
                'appointment_id' => $appointment->id,
                'room_id' => $roomId,
                'patient_id' => $appointment->patient_id,
                'dentist_id' => $appointment->dentist_id,
                'display_screen_id' => $displayScreen?->id,
                'called_at' => now(),
                'is_recall' => $isRecall,
                'created_by' => auth()->id(),
            ]);
        });
    }

    public function callNext(Room $room, ?DisplayScreen $displayScreen = null): QueueCall
    {
        $appointment = $this->nextAppointmentForRoom($room);

        if ($appointment === null) {
            throw ValidationException::withMessages([
                'appointment' => 'No hay pacientes en cola para este consultorio.',
            ]);
        }

        if (in_array($appointment->status, [AppointmentStatus::Scheduled, AppointmentStatus::Confirmed, AppointmentStatus::Requested], true)) {
            $appointment = $this->booking->transition($appointment, AppointmentStatus::Waiting);
        }

        return $this->recordCall($appointment, $displayScreen, false);
    }

    public function recall(Appointment $appointment, ?DisplayScreen $displayScreen = null): QueueCall
    {
        return $this->recordCall($appointment, $displayScreen, true);
    }

    public function nextAppointmentForRoom(Room $room): ?Appointment
    {
        $day = ClinicClock::today();
        $start = ClinicClock::fromLocal($day->toDateString(), '00:00');
        $end = ClinicClock::fromLocal($day->toDateString(), '23:59');

        $waiting = Appointment::query()
            ->where('room_id', $room->id)
            ->where('status', AppointmentStatus::Waiting)
            ->whereBetween('starts_at', [$start, $end])
            ->orderBy('starts_at')
            ->first();

        if ($waiting !== null) {
            return $waiting;
        }

        return Appointment::query()
            ->where('room_id', $room->id)
            ->whereIn('status', [
                AppointmentStatus::Scheduled,
                AppointmentStatus::Confirmed,
                AppointmentStatus::Requested,
            ])
            ->whereBetween('starts_at', [$start, $end])
            ->orderBy('starts_at')
            ->first();
    }

    /**
     * @return Collection<int, QueueCall>
     */
    public function recentCallsForScreen(DisplayScreen $screen, int $limit = 5): Collection
    {
        $roomIds = $screen->rooms()->pluck('rooms.id');

        return QueueCall::query()
            ->with(['room', 'patient', 'dentist'])
            ->whereIn('room_id', $roomIds)
            ->orderByDesc('called_at')
            ->limit($limit)
            ->get();
    }

    public function latestCallForScreen(DisplayScreen $screen): ?QueueCall
    {
        return $this->recentCallsForScreen($screen, 1)->first();
    }

    /**
     * @return Collection<int, Appointment>
     */
    public function todayAppointmentsForRoom(Room $room): Collection
    {
        $day = ClinicClock::today();
        $start = ClinicClock::fromLocal($day->toDateString(), '00:00');
        $end = ClinicClock::fromLocal($day->toDateString(), '23:59');

        return Appointment::query()
            ->with(['patient', 'service'])
            ->where('room_id', $room->id)
            ->whereBetween('starts_at', [$start, $end])
            ->whereNotIn('status', [AppointmentStatus::Cancelled])
            ->orderBy('starts_at')
            ->get();
    }

    public function waitingCountForScreen(DisplayScreen $screen): int
    {
        return $this->statusCountsForScreen($screen)['waiting'];
    }

    /**
     * @return array{in_chair: int, waiting: int, citado: int}
     */
    public function statusCountsForScreen(DisplayScreen $screen): array
    {
        $roomIds = $screen->rooms()->pluck('rooms.id');
        $day = ClinicClock::today();
        $start = ClinicClock::fromLocal($day->toDateString(), '00:00');
        $end = ClinicClock::fromLocal($day->toDateString(), '23:59');

        $rows = Appointment::query()
            ->whereIn('room_id', $roomIds)
            ->whereBetween('starts_at', [$start, $end])
            ->whereNotIn('status', [AppointmentStatus::Cancelled, AppointmentStatus::Completed, AppointmentStatus::NoShow])
            ->get(['status']);

        $counts = ['in_chair' => 0, 'waiting' => 0, 'citado' => 0];
        foreach ($rows as $row) {
            if ($row->status === AppointmentStatus::InChair) {
                $counts['in_chair']++;
            } elseif ($row->status === AppointmentStatus::Waiting) {
                $counts['waiting']++;
            } elseif (self::isTvCitado($row->status)) {
                $counts['citado']++;
            }
        }

        return $counts;
    }

    public static function tvStatusLabel(AppointmentStatus $status): string
    {
        return match ($status) {
            AppointmentStatus::InChair => 'EN ATENCIÓN',
            AppointmentStatus::Waiting => 'EN ESPERA',
            default => 'CITADO',
        };
    }

    public static function tvStatusColor(AppointmentStatus $status): string
    {
        return match ($status) {
            AppointmentStatus::InChair => 'ok',
            AppointmentStatus::Waiting => 'warn',
            default => 'accent',
        };
    }

    public static function isTvCitado(AppointmentStatus $status): bool
    {
        return in_array($status, [
            AppointmentStatus::Scheduled,
            AppointmentStatus::Confirmed,
            AppointmentStatus::Requested,
        ], true);
    }
}

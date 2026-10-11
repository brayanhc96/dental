<?php

namespace Database\Seeders;

use App\Enums\AppointmentStatus;
use App\Enums\DisplayMediaKind;
use App\Models\DisplayMediaItem;
use App\Models\DisplayScreen;
use App\Models\Patient;
use App\Models\ProfessionalSchedule;
use App\Models\Room;
use App\Models\User;
use App\Services\AppointmentBookingService;
use App\Services\WaitingRoomService;
use App\Support\ClinicClock;
use Illuminate\Database\Seeder;

/**
 * Demo local sala de espera. Token de pantalla «sala-principal»: demo-tv-token-seed-only-local
 */
class WaitingRoomDemoSeeder extends Seeder
{
    public function run(): void
    {
        $plainToken = 'demo-tv-token-seed-only-local';
        $rooms = Room::query()->where('is_active', true)->orderBy('sort_order')->take(2)->get();

        $screen = DisplayScreen::query()
            ->withoutGlobalScope('clinic')
            ->where('clinic_id', 1)
            ->where('code', 'sala-principal')
            ->first();

        if ($screen === null) {
            $screen = DisplayScreen::query()->create([
                'clinic_id' => 1,
                'code' => 'sala-principal',
                'name' => 'Sala principal',
                'access_token_hash' => hash('sha256', $plainToken),
                'footer_text' => 'Agenda tu cita en www.consultorio.test',
                'poll_interval_seconds' => 4,
                'voice_enabled' => true,
                'is_active' => true,
            ]);
        } else {
            // Demo local: re-sincroniza token conocido si la pantalla ya existía (p. ej. tras «Regenerar token»).
            $screen->forceFill([
                'access_token_hash' => hash('sha256', $plainToken),
                'is_active' => true,
            ])->save();
        }

        $screen->rooms()->sync($rooms->pluck('id'));

        DisplayMediaItem::query()->firstOrCreate(
            [
                'clinic_id' => 1,
                'display_screen_id' => $screen->id,
                'kind' => DisplayMediaKind::Image,
                'title' => 'Bienvenida',
            ],
            [
                'path' => null,
                'external_url' => null,
                'sort_order' => 1,
                'is_active' => true,
            ],
        );

        $dentist = User::query()->whereHas('roles', fn ($q) => $q->where('name', 'dentist'))->first()
            ?? User::query()->where('email', 'admin@consultorio.test')->first();

        if ($dentist === null) {
            return;
        }

        $weekday = ClinicClock::today()->dayOfWeekIso;
        ProfessionalSchedule::query()->firstOrCreate([
            'clinic_id' => 1,
            'user_id' => $dentist->id,
            'weekday' => $weekday,
            'start_time' => '08:00:00',
            'end_time' => '20:00:00',
        ]);

        $book = app(AppointmentBookingService::class);
        $waiting = app(WaitingRoomService::class);
        $room = $rooms->first();

        if ($room === null) {
            return;
        }

        $patient = Patient::factory()->create([
            'first_names' => 'Diego',
            'paternal_surname' => 'Gonzales',
            'maternal_surname' => 'Villalobos',
        ]);

        $appointment = $book->create([
            'patient_id' => $patient->id,
            'dentist_id' => $dentist->id,
            'room_id' => $room->id,
            'starts_at' => ClinicClock::fromLocal(ClinicClock::today()->toDateString(), '10:00'),
            'ends_at' => ClinicClock::fromLocal(ClinicClock::today()->toDateString(), '11:00'),
        ]);

        $book->transition($appointment, AppointmentStatus::Waiting);
        $waiting->recordCall($appointment->fresh(), $screen);
    }
}
